<?php

namespace App\Modules\Pipeline\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Support\DuplicateDetector;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Pipeline\Actions\CreateLead;
use App\Modules\Pipeline\Http\Requests\OpportunityRequest;
use App\Modules\Pipeline\Models\LeadSource;
use App\Modules\Pipeline\Models\LostReason;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Pipeline\Support\LeadAssigner;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Tasks\Models\Task;
use App\Modules\Visits\Models\Visit;
use App\Support\Enums\InteractionKind;
use App\Support\Enums\OpportunityStage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class OpportunityController extends Controller
{
    public function index(Request $request, LeadAssigner $assigner): View
    {
        Gate::authorize('viewAny', Opportunity::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'owner_id' => ['nullable', 'integer'],
            'source_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'service' => ['nullable', 'in:'.implode(',', array_keys(OpportunityRequest::SERVICES))],
            'tier' => ['nullable', 'in:A,B,C'],
            'view' => ['nullable', 'in:kanban,table'],
        ]);

        $closedSince = now()->subDays(30);

        $opportunities = Opportunity::query()
            ->visibleTo($request->user())
            ->whereNotNull('owner_id')
            ->when($filters['owner_id'] ?? null, fn ($q, $v) => $q->where('owner_id', $v))
            ->when($filters['source_id'] ?? null, fn ($q, $v) => $q->where('source_id', $v))
            ->when($filters['branch_id'] ?? null, fn ($q, $v) => $q->where('branch_id', $v))
            ->when($filters['service'] ?? null, fn ($q, $v) => $q->whereJsonContains('service_types', $v))
            ->when($filters['tier'] ?? null, fn ($q, $v) => $q->whereHas('customer', fn ($c) => $c->where('tier', $v)))
            ->when($filters['q'] ?? null, function ($q, $term): void {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)));
            })
            ->where(fn ($q) => $q->whereNotIn('stage', ['won', 'lost'])->orWhere('closed_at', '>=', $closedSince))
            ->with(['customer:id,name,tier,deleted_at', 'customer.primaryContact', 'owner:id,name', 'source:id,name'])
            ->orderByDesc('id')
            ->get()
            ->groupBy(fn (Opportunity $o) => $o->stage->value);

        $stages = collect(OpportunityStage::cases())->map(fn (OpportunityStage $stage) => [
            'stage' => $stage,
            'items' => $opportunities->get($stage->value, collect()),
        ]);

        $oppIds = fn ($query) => $query->whereNotNull('opportunity_id')->pluck('opportunity_id')->flip();

        return view('pipeline.board', [
            'pendingQuotes' => $oppIds(Quotation::query()->where('status', 'pending_approval')),
            'lateTasks' => $oppIds(Task::query()->open()->where('due_at', '<', now()->startOfDay())),
            'approvedVisits' => $oppIds(Visit::query()->where('approval', 'approved')->where('status', 'planned')),
            'branches' => Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'services' => OpportunityRequest::SERVICES,
            'total' => $opportunities->flatten(1)->count(),
            'columns' => $stages,
            'filters' => $filters,
            'owners' => $assigner->candidates(),
            'sources' => LeadSource::query()->orderBy('id')->get(),
            'lostReasons' => LostReason::query()->where('active', true)->orderBy('id')->get(),
            'unassignedCount' => Opportunity::query()->unassigned()->count(),
            'canCreate' => $request->user()->can('pipeline.create'),
            'canMove' => $request->user()->can('pipeline.update'),
        ]);
    }

    public function create(Request $request, Access $access): View
    {
        Gate::authorize('create', Opportunity::class);

        $customer = $request->filled('customer_id')
            ? Customer::query()->visibleTo($request->user())->find($request->integer('customer_id'))
            : null;

        return view('pipeline.form', [
            'customer' => $customer,
            'branches' => Branch::query()->where('active', true)->orderBy('name')->get(),
            'sources' => LeadSource::query()->where('active', true)->orderBy('id')->get(),
            'owners' => $access->levelFor($request->user()) === AccessLevel::Own ? collect() : app(LeadAssigner::class)->candidates(),
            'services' => OpportunityRequest::SERVICES,
        ]);
    }

    public function store(OpportunityRequest $request, CreateLead $createLead, DuplicateDetector $detector, Access $access): RedirectResponse
    {
        Gate::authorize('create', Opportunity::class);

        $validated = $request->validated();
        $user = $request->user();
        $ownLevel = $access->levelFor($user) === AccessLevel::Own;

        $existing = null;

        if (! empty($validated['customer_id'])) {
            $existing = Customer::query()->visibleTo($user)->find($validated['customer_id']);
            abort_if($existing === null, 403);
        } elseif (! $request->boolean('confirm_duplicate')) {
            $matches = $detector->find([
                'name' => $validated['customer_name'],
                'phones' => [$validated['contact_phone'] ?? null, $validated['contact_whatsapp'] ?? null],
                'emails' => [$validated['contact_email'] ?? null],
            ]);

            if ($matches->isNotEmpty()) {
                return back()->withInput()->with('duplicates', $matches->map(fn (array $m) => [
                    'id' => $m['customer']->getKey(),
                    'name' => $m['customer']->name,
                    'owner' => $m['customer']->owner?->name,
                    'reasons' => implode(', ', $m['matched_on']),
                ])->all());
            }
        }

        $data = [
            'title' => $validated['title'],
            'service_types' => $validated['service_types'] ?? [],
            'est_value_idr' => (int) ($validated['est_value_idr'] ?? 0),
            'source_id' => $validated['source_id'] ?? null,
            'branch_id' => $ownLevel ? $access->membership($user)?->branch_id : ($validated['branch_id'] ?? null),
            'owner_id' => $ownLevel ? $user->getKey() : ($validated['owner_id'] ?? null),
        ];

        if ($existing) {
            $data['customer_id'] = $existing->getKey();
            $data['branch_id'] ??= $existing->branch_id;
        } else {
            $data['customer'] = [
                'name' => $validated['customer_name'],
                'entity_type' => $validated['customer_entity_type'] ?? 'company',
                'industry' => $validated['customer_industry'] ?? null,
                'city' => $validated['customer_city'] ?? null,
            ];
            $data['contact'] = [
                'name' => $validated['contact_name'] ?? null,
                'phone_e164' => $validated['contact_phone'] ?? null,
                'whatsapp_e164' => $validated['contact_whatsapp'] ?? null,
                'email' => $validated['contact_email'] ?? null,
                'consent_source' => 'manual',
            ];
        }

        $opportunity = $createLead->handle($data, $user);

        return redirect()->route('opportunities.show', $opportunity)->with('status', $data['owner_id'] ? 'Opportunity dibuat.' : 'Lead dibuat dan masuk ke Inbox Lead.');
    }

    public function show(Request $request, Opportunity $opportunity): View
    {
        Gate::authorize('view', $opportunity);

        $opportunity->load([
            'customer.primaryContact', 'owner:id,name', 'branch', 'source', 'lostReason',
            'history' => fn ($q) => $q->with('user:id,name'),
            'tasks' => fn ($q) => $q->with('assignee:id,name')->orderByRaw('done_at is null desc')->orderBy('due_at'),
            'interactions' => fn ($q) => $q->with('user:id,name')->latest('occurred_at')->limit(20),
        ]);

        return view('pipeline.show', [
            'opportunity' => $opportunity,
            'canUpdate' => Gate::allows('update', $opportunity),
            'stages' => OpportunityStage::cases(),
            'lostReasons' => LostReason::query()->where('active', true)->orderBy('id')->get(),
            'sources' => LeadSource::query()->where('active', true)->orderBy('id')->get(),
            'services' => OpportunityRequest::SERVICES,
            'kinds' => InteractionKind::cases(),
        ]);
    }

    public function update(OpportunityRequest $request, Opportunity $opportunity): RedirectResponse
    {
        Gate::authorize('update', $opportunity);

        $opportunity->fill($request->safe()->only(['title', 'service_types', 'est_value_idr', 'source_id']))->save();

        return back()->with('status', 'Opportunity diperbarui.');
    }
}
