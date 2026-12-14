<?php

namespace App\Modules\Customers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Analytics\Support\RetentionScanner;
use App\Modules\Customers\Http\Requests\CustomerRequest;
use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\DuplicateCandidate;
use App\Modules\Customers\Support\DuplicateDetector;
use App\Modules\Documents\Models\Document;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Pipeline\Models\LeadSource;
use App\Modules\Pipeline\Support\LeadAssigner;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Tasks\Models\Task;
use App\Support\Enums\CustomerStatus;
use App\Support\Enums\EntityType;
use App\Support\Enums\InteractionKind;
use App\Support\Enums\Tier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Customer::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'tier' => ['nullable', 'in:A,B,C'],
            'status' => ['nullable', 'in:prospect,active,inactive'],
            'branch_id' => ['nullable', 'integer'],
            'industry' => ['nullable', 'string', 'max:80'],
        ]);

        $customers = Customer::query()
            ->visibleTo($request->user())
            ->search($filters['q'] ?? null)
            ->when($filters['tier'] ?? null, fn ($q, $v) => $q->where('tier', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['branch_id'] ?? null, fn ($q, $v) => $q->where('branch_id', $v))
            ->when($filters['industry'] ?? null, fn ($q, $v) => $q->where('industry', $v))
            ->with(['owner:id,name', 'branch', 'primaryContact'])
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $canResolve = $request->user()->can('imports.approve');

        return view('customers.index', [
            'pendingDuplicates' => $canResolve ? DuplicateCandidate::query()->whereNull('decision')->count() : 0,
            'duplicateSamples' => $canResolve ? DuplicateCandidate::query()->whereNull('decision')->with(['customer:id,name,city,deleted_at'])->latest('id')->limit(3)->get() : collect(),
            'customers' => $customers,
            'filters' => $filters,
            'branches' => Branch::query()->orderBy('name')->get(),
            'industries' => Customer::query()->visibleTo($request->user())->whereNotNull('industry')->distinct()->orderBy('industry')->pluck('industry'),
            'tiers' => Tier::cases(),
            'statuses' => CustomerStatus::cases(),
        ]);
    }

    public function create(Request $request, Access $access): View
    {
        Gate::authorize('create', Customer::class);

        return view('customers.form', $this->formData($request, $access, new Customer));
    }

    public function store(CustomerRequest $request, Access $access, DuplicateDetector $detector): RedirectResponse
    {
        Gate::authorize('create', Customer::class);

        $data = $this->customerAttributes($request, $access);

        $matches = $request->boolean('confirm_duplicate') ? collect() : $detector->find([
            'name' => $data['name'],
            'npwp' => $data['npwp'] ?? null,
            'phones' => [$request->input('contact_phone'), $request->input('contact_whatsapp')],
            'emails' => [$request->input('contact_email')],
        ]);

        if ($matches->isNotEmpty()) {
            return back()->withInput()->with('duplicates', $this->presentMatches($matches));
        }

        $customer = DB::transaction(function () use ($data, $request): Customer {
            $customer = new Customer($data);
            $customer->save();

            if (filled($request->input('contact_name')) || filled($request->input('contact_phone')) || filled($request->input('contact_whatsapp')) || filled($request->input('contact_email'))) {
                (new Contact([
                    'customer_id' => $customer->getKey(),
                    'name' => $request->input('contact_name') ?: $customer->name,
                    'job_title' => $request->input('contact_title'),
                    'phone_e164' => $request->input('contact_phone'),
                    'whatsapp_e164' => $request->input('contact_whatsapp'),
                    'email' => $request->input('contact_email'),
                    'consent_source' => 'manual',
                ]))->save();
            }

            return $customer;
        });

        return redirect()->route('customers.show', $customer)->with('status', 'Customer disimpan.');
    }

    public function show(Request $request, Customer $customer, LeadAssigner $assigner): View
    {
        Gate::authorize('view', $customer);

        $customer->load([
            'owner:id,name', 'branch',
            'contacts' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('name'),
            'opportunities' => fn ($q) => $q->with(['source', 'owner:id,name'])->latest('id'),
            'interactions' => fn ($q) => $q->with('user:id,name')->latest('occurred_at')->limit(30),
            'tasks' => fn ($q) => $q->open()->with('assignee:id,name')->orderBy('due_at')->limit(10),
        ]);

        return view('customers.show', [
            'customer' => $customer,
            'canUpdate' => Gate::allows('update', $customer),
            'kinds' => InteractionKind::cases(),
            'sources' => LeadSource::query()->where('active', true)->orderBy('id')->get(),
            'documents' => $request->user()->can('documents.view') ? Document::query()->where('customer_id', $customer->getKey())->with('uploader:id,name')->latest('id')->limit(100)->get() : null,
            'activeOpportunity' => $customer->opportunities->first(fn ($o) => ! in_array($o->stage->value, ['won', 'lost'], true)),
            'latestQuotation' => $request->user()->can('quotations.view') ? Quotation::query()->where('customer_id', $customer->getKey())->latest('id')->first(['id', 'number', 'status', 'valid_until', 'title', 'currency', 'total']) : null,
            'retention' => $request->user()->can('retention.view') ? [
                'dormantDays' => (int) config('crm.retention.dormant_days'),
                'contractDays' => (int) config('crm.retention.contract_days'),
                'daysSinceOrder' => $customer->last_order_on ? (int) $customer->last_order_on->diffInDays(now(), true) : null,
                'dormant' => $customer->status->value === 'active' && $customer->last_order_on !== null && $customer->last_order_on->lt(now()->subDays((int) config('crm.retention.dormant_days'))->startOfDay()),
                'contractSoon' => $customer->contract_ends_on !== null && $customer->contract_ends_on->between(now()->startOfDay(), now()->addDays((int) config('crm.retention.contract_days'))->endOfDay()),
                'openTask' => Task::query()->open()->where('customer_id', $customer->getKey())->where('origin', RetentionScanner::ORIGIN)->exists(),
                'canAct' => $request->user()->can('retention.update'),
            ] : null,
            'canUploadDocument' => $request->user()->can('documents.create'),
            'canDeleteDocument' => $request->user()->can('documents.delete') && Gate::allows('update', $customer),
            'documentCategories' => Document::CATEGORIES,
        ]);
    }

    public function edit(Request $request, Customer $customer, Access $access): View
    {
        Gate::authorize('update', $customer);

        return view('customers.form', $this->formData($request, $access, $customer));
    }

    public function update(CustomerRequest $request, Customer $customer, Access $access): RedirectResponse
    {
        Gate::authorize('update', $customer);

        $data = $this->customerAttributes($request, $access, $customer);
        $customer->fill($data)->save();

        return redirect()->route('customers.show', $customer)->with('status', 'Perubahan disimpan.');
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        Gate::authorize('delete', $customer);

        $customer->delete();

        return redirect()->route('customers.index')->with('status', 'Customer dihapus.');
    }

    /**
     * Atribut yang boleh disimpan. Sales selalu menjadi owner customer miliknya dan tidak
     * bisa memindahkan cabang, owner, atau titik lokasi.
     *
     * @return array<string, mixed>
     */
    private function customerAttributes(CustomerRequest $request, Access $access, ?Customer $existing = null): array
    {
        $data = $request->safe()->only([
            'entity_type', 'name', 'npwp', 'industry', 'tier', 'city', 'address', 'branch_id', 'owner_id', 'status',
            'lat', 'lng', 'transport_modes', 'main_ports', 'commodities', 'contract_ends_on', 'last_order_on',
        ]);

        $user = $request->user();

        if ($access->levelFor($user) === AccessLevel::Own) {
            $data['owner_id'] = $existing?->owner_id ?? $user->getKey();
            $data['branch_id'] = $existing ? $existing->branch_id : $access->membership($user)?->branch_id;

            // Titik lokasi jadi acuan verifikasi kunjungan: sales mengajukan koreksi, tidak mengubah langsung.
            unset($data['lat'], $data['lng']);
        }

        if (! $existing) {
            $data['status'] = $data['status'] ?? CustomerStatus::Prospect->value;
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Request $request, Access $access, Customer $customer): array
    {
        $isOwnLevel = $access->levelFor($request->user()) === AccessLevel::Own;

        return [
            'customer' => $customer,
            'branches' => Branch::query()->orderBy('name')->get(),
            'owners' => $isOwnLevel ? collect() : app(LeadAssigner::class)->candidates(),
            'restricted' => $isOwnLevel,
            'entityTypes' => EntityType::cases(),
            'tiers' => Tier::cases(),
            'statuses' => CustomerStatus::cases(),
        ];
    }

    /**
     * @param  Collection<int, array{customer: Customer, matched_on: list<string>}>  $matches
     * @return list<array{id: int, name: string, owner: ?string, reasons: string}>
     */
    private function presentMatches($matches): array
    {
        return $matches->map(fn (array $m) => [
            'id' => $m['customer']->getKey(),
            'name' => $m['customer']->name,
            'owner' => $m['customer']->owner?->name,
            'reasons' => implode(', ', $m['matched_on']),
        ])->all();
    }
}
