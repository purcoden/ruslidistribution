<?php

namespace App\Modules\Quotations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Models\Customer;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Quotations\Actions\SaveQuotation;
use App\Modules\Quotations\Http\Requests\QuotationRequest;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationTemplate;
use App\Modules\Quotations\Models\RateInquiry;
use App\Modules\Quotations\Support\QuotationRuleException;
use App\Modules\Settings\Models\MasterUnit;
use App\Support\CompanyContext;
use App\Support\Currency;
use App\Support\Enums\QuotationStatus;
use App\Support\Enums\RateInquiryStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class QuotationController extends Controller
{
    public function index(Request $request, Access $access): View
    {
        Gate::authorize('viewAny', Quotation::class);

        $user = $request->user();
        $canApprove = $access->levelFor($user) !== AccessLevel::Own && $user->can('quotations.approve');

        $tabs = ['draft' => 'Draft'];
        if ($canApprove) {
            $tabs['approval'] = 'Perlu approval';
        }
        $tabs += ['active' => 'Berjalan', 'closed' => 'Selesai'];

        $tab = $request->validate(['tab' => ['nullable', 'string']])['tab'] ?? 'draft';
        abort_unless(isset($tabs[$tab]), 404);

        $groups = [
            'draft' => [QuotationStatus::Draft],
            'approval' => [QuotationStatus::PendingApproval],
            'active' => [QuotationStatus::Approved, QuotationStatus::Sent],
            'closed' => [QuotationStatus::Accepted, QuotationStatus::Rejected, QuotationStatus::Expired],
        ];
        $base = fn (string $key) => $access->scopeVisible(Quotation::query(), $user)
            ->whereIn('status', array_map(fn ($s) => $s->value, $groups[$key]));

        $counts = [];
        foreach (array_keys($tabs) as $key) {
            $counts[$key] = $base($key)->count();
        }

        return view('quotations.index', [
            'quotations' => $base($tab)->with(['customer:id,name,deleted_at', 'owner:id,name'])->latest('id')->limit(100)->get(),
            'tabs' => $tabs,
            'tab' => $tab,
            'counts' => $counts,
            'canCreate' => $user->can('quotations.create'),
        ]);
    }

    public function create(Request $request, Access $access): View
    {
        Gate::authorize('create', Quotation::class);

        $quotation = new Quotation([
            'valid_until' => now()->addDays((int) config('crm.quotation.validity_days')),
            'tax_rate' => config('crm.quotation.default_tax_rate'),
            'terms' => config('crm.quotation.default_terms'),
            'customer_id' => $request->integer('customer_id') ?: null,
            'opportunity_id' => $request->integer('opportunity_id') ?: null,
        ]);

        $items = [['section' => '', 'description' => '', 'unit' => '', 'qty' => 1, 'unit_price' => '', 'unit_cost' => '']];

        if ($request->filled('template')) {
            $template = QuotationTemplate::query()->find($request->integer('template'));

            if ($template) {
                $quotation->forceFill([
                    'title' => $template->title, 'currency' => $template->currency, 'tax_rate' => $template->tax_rate,
                    'terms' => $template->terms, 'valid_until' => now()->addDays($template->validity_days),
                ]);
                $items = collect($template->items)->map(fn ($i) => [
                    'section' => $i['section'] ?? '', 'description' => $i['description'], 'unit' => $i['unit'] ?? '', 'qty' => $i['qty'],
                    'unit_price' => $template->currency->plain($i['unit_price']), 'unit_cost' => '',
                ])->all();
            }
        }

        if ($request->filled('rate_inquiry_id')) {
            $inquiry = RateInquiry::query()->whereKey($request->integer('rate_inquiry_id'))->first();

            if ($inquiry && Gate::allows('view', $inquiry) && $inquiry->status === RateInquiryStatus::Answered) {
                $quotation->customer_id = $inquiry->customer_id;
                $quotation->rate_inquiry_id = $inquiry->getKey();
                $quotation->opportunity_id = $inquiry->opportunity_id;
                $quotation->title = 'Penawaran '.$inquiry->routeLabel();
                $quotation->currency = $inquiry->currency;
                $items = [['description' => $inquiry->routeLabel().' — '.$inquiry->cargo, 'unit' => '', 'qty' => 1, 'unit_price' => '', 'unit_cost' => $inquiry->currency->plain($inquiry->answer_cost)]];
            }
        }

        return view('quotations.form', $this->formData($request, $access, $quotation, $items));
    }

    public function store(QuotationRequest $request, SaveQuotation $save): RedirectResponse
    {
        Gate::authorize('create', Quotation::class);

        $customer = Customer::query()->findOrFail($request->integer('customer_id'));
        Gate::authorize('view', $customer);

        try {
            $quotation = $save->handle($request->user(), $customer, $request->validated());
        } catch (QuotationRuleException $e) {
            return back()->withInput()->withErrors([$e->field ?? 'items' => $e->getMessage()]);
        }

        return redirect()->route('quotations.show', $quotation)->with('status', 'Draft disimpan. Periksa lalu ajukan.');
    }

    public function show(Request $request, Quotation $quotation): View
    {
        Gate::authorize('view', $quotation);

        $quotation->load(['customer.primaryContact', 'owner:id,name', 'items.section', 'sections', 'opportunity:id,title', 'rateInquiry:id,origin,destination']);

        return view('quotations.show', [
            'quotation' => $quotation,
            'minMargin' => (float) app(CompanyContext::class)->current()->min_margin_pct,
            'can' => [
                'update' => Gate::allows('update', $quotation),
                'approve' => Gate::allows('approve', $quotation),
                'download' => Gate::allows('download', $quotation),
                'delete' => Gate::allows('delete', $quotation),
            ],
            'revisions' => $quotation->parent_id || $quotation->revision_no > 0
                ? Quotation::query()->where(fn ($q) => $q->where('id', $quotation->parent_id)->orWhere('parent_id', $quotation->parent_id))->orderBy('revision_no')->get(['id', 'number', 'status'])
                : Quotation::query()->where('parent_id', $quotation->getKey())->orderBy('revision_no')->get(['id', 'number', 'status']),
            'emailSuggestions' => $quotation->customer->contacts()->whereNotNull('email')->where('active', true)->orderByDesc('is_primary')->pluck('email')->unique()->values(),
            'defaultMessage' => 'Yth. '.($quotation->customer->primaryContact?->name ?? 'Bapak/Ibu').",\n\nBersama email ini kami lampirkan penawaran ".$quotation->title.' untuk '.$quotation->customer->name.'. Penawaran berlaku sampai '.$quotation->valid_until->translatedFormat('j F Y').".\n\nSilakan hubungi kami bila ada yang ingin didiskusikan.",
            'defaultSubject' => 'Penawaran '.$quotation->title.' · '.$quotation->number,
        ]);
    }

    public function edit(Request $request, Quotation $quotation, Access $access): View|RedirectResponse
    {
        Gate::authorize('update', $quotation);

        if (! $quotation->isEditable()) {
            return redirect()->route('quotations.show', $quotation)->withErrors(['status' => 'Hanya draft yang bisa diubah.']);
        }

        $quotation->load('items.section');
        $items = $quotation->items->map(fn ($i) => [
            'section' => $i->section?->title ?? '', 'description' => $i->description, 'unit' => $i->unit, 'qty' => $i->qty,
            'unit_price' => $quotation->currency->plain($i->unit_price), 'unit_cost' => $quotation->currency->plain($i->unit_cost),
        ])->all();

        return view('quotations.form', $this->formData($request, $access, $quotation, $items));
    }

    public function update(QuotationRequest $request, Quotation $quotation, SaveQuotation $save): RedirectResponse
    {
        Gate::authorize('update', $quotation);

        $customer = Customer::query()->findOrFail($request->integer('customer_id'));
        Gate::authorize('view', $customer);

        try {
            $save->handle($request->user(), $customer, $request->validated(), $quotation);
        } catch (QuotationRuleException $e) {
            return back()->withInput()->withErrors([$e->field ?? 'items' => $e->getMessage()]);
        }

        return redirect()->route('quotations.show', $quotation)->with('status', 'Perubahan disimpan.');
    }

    public function destroy(Quotation $quotation): RedirectResponse
    {
        Gate::authorize('delete', $quotation);

        $quotation->delete();

        return redirect()->route('quotations.index')->with('status', 'Draft dihapus.');
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private function formData(Request $request, Access $access, Quotation $quotation, array $items): array
    {
        $user = $request->user();
        $own = $access->levelFor($user) === AccessLevel::Own;

        return [
            'quotation' => $quotation,
            'items' => old('items', $items),
            'customers' => Customer::query()->visibleTo($user)->orderBy('name')->limit(500)->get(['id', 'name', 'city']),
            'opportunities' => Opportunity::query()
                ->when($own, fn ($q) => $q->where('owner_id', $user->getKey()))
                ->whereNotIn('stage', ['won', 'lost'])->orderByDesc('id')->limit(300)->get(['id', 'customer_id', 'title']),
            'minMargin' => (float) app(CompanyContext::class)->current()->min_margin_pct,
            'currencies' => Currency::active(),
            'units' => MasterUnit::activeNames(),
            'templates' => QuotationTemplate::query()->orderBy('name')->get(['id', 'name']),
        ];
    }
}
