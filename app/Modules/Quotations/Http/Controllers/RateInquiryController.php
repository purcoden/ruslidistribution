<?php

namespace App\Modules\Quotations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Campaigns\Models\WaMessage;
use App\Modules\Customers\Models\Customer;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Pipeline\Http\Requests\OpportunityRequest;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Quotations\Actions\AnswerRateInquiry;
use App\Modules\Quotations\Http\Requests\RateInquiryRequest;
use App\Modules\Quotations\Models\RateInquiry;
use App\Modules\Quotations\Support\QuotationRuleException;
use App\Support\Currency;
use App\Support\Enums\RateInquiryStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RateInquiryController extends Controller
{
    public function index(Request $request, Access $access): View
    {
        Gate::authorize('viewAny', RateInquiry::class);

        $tabs = ['open' => 'Menunggu harga', 'answered' => 'Sudah dijawab', 'closed' => 'Ditutup'];
        $tab = $request->validate(['tab' => ['nullable', 'in:open,answered,closed']])['tab'] ?? 'open';
        $user = $request->user();

        $base = fn (string $status) => $access->scopeVisible(RateInquiry::query(), $user, 'requested_by')->where('status', $status);

        $counts = [];
        foreach (array_keys($tabs) as $key) {
            $counts[$key] = $base($key)->count();
        }

        $sla = (int) config('crm.rate_inquiry.sla_hours');
        $window = $access->scopeVisible(RateInquiry::query(), $user, 'requested_by')->whereNotNull('answered_at')->where('answered_at', '>=', now()->subDays(30))->get(['created_at', 'answered_at']);
        $minutes = $window->map(fn ($i) => $i->created_at->diffInMinutes($i->answered_at, true));

        $formData = [];
        if ($user->can('rate_inquiries.create')) {
            $own = $access->levelFor($user) === AccessLevel::Own;
            $formData = [
                'waMessage' => null,
                'customers' => Customer::query()->visibleTo($user)->orderBy('name')->limit(500)->get(['id', 'name', 'city']),
                'opportunities' => Opportunity::query()->when($own, fn ($q) => $q->where('owner_id', $user->getKey()))->whereNotIn('stage', ['won', 'lost'])->orderByDesc('id')->limit(300)->get(['id', 'customer_id', 'title']),
                'services' => OpportunityRequest::SERVICES,
                'selected' => null,
            ];
        }

        return view('rate-inquiries.index', $formData + [
            'slaHours' => $sla,
            'overdue' => $access->scopeVisible(RateInquiry::query(), $user, 'requested_by')->where('status', 'open')->where('created_at', '<', now()->subHours($sla))->count(),
            'avgMinutes' => $minutes->isEmpty() ? null : (int) round($minutes->avg()),
            'withinSlaPct' => $minutes->isEmpty() ? null : (int) round($minutes->filter(fn ($m) => $m <= $sla * 60)->count() / $minutes->count() * 100),
            'answered30' => $minutes->count(),
            'inquiries' => $base($tab)->with(['customer:id,name,deleted_at', 'requester:id,name'])->latest('id')->limit(100)->get(),
            'tabs' => $tabs,
            'tab' => $tab,
            'counts' => $counts,
            'canCreate' => $user->can('rate_inquiries.create'),
        ]);
    }

    public function create(Request $request, Access $access): View
    {
        Gate::authorize('create', RateInquiry::class);

        $user = $request->user();
        $own = $access->levelFor($user) === AccessLevel::Own;

        $wa = $request->integer('wa_message') ? WaMessage::query()->where('direction', 'in')->with('customer:id,name')->find($request->integer('wa_message')) : null;
        if ($wa && ! Gate::allows('view', $wa)) {
            $wa = null;
        }

        return view('rate-inquiries.create', [
            'waMessage' => $wa,
            'customers' => Customer::query()->visibleTo($user)->orderBy('name')->limit(500)->get(['id', 'name', 'city']),
            'opportunities' => Opportunity::query()
                ->when($own, fn ($q) => $q->where('owner_id', $user->getKey()))
                ->whereNotIn('stage', ['won', 'lost'])->orderByDesc('id')->limit(300)->get(['id', 'customer_id', 'title']),
            'services' => OpportunityRequest::SERVICES,
            'selected' => $request->integer('customer_id') ?: $wa?->customer_id,
        ]);
    }

    public function store(RateInquiryRequest $request): RedirectResponse
    {
        Gate::authorize('create', RateInquiry::class);

        $customer = Customer::query()->findOrFail($request->integer('customer_id'));
        Gate::authorize('view', $customer);

        if ($request->filled('opportunity_id')) {
            $matches = Opportunity::query()->whereKey($request->integer('opportunity_id'))->where('customer_id', $customer->getKey())->exists();

            if (! $matches) {
                return back()->withInput()->withErrors(['opportunity_id' => 'Opportunity tidak cocok dengan customer ini.']);
            }
        }

        $inquiry = new RateInquiry($request->safe()->only(['customer_id', 'opportunity_id', 'service_type', 'origin', 'destination', 'cargo', 'volume', 'ready_on', 'notes']));
        $inquiry->requested_by = $request->user()->getKey();
        $inquiry->branch_id = $customer->branch_id;
        $inquiry->save();

        // Dicatat dari balasan WhatsApp: pesan itu dianggap sudah ditangani.
        $wa = $request->integer('wa_message') ? WaMessage::query()->where('direction', 'in')->find($request->integer('wa_message')) : null;
        if ($wa && Gate::allows('handle', $wa)) {
            $wa->forceFill(['handled_at' => $wa->handled_at ?? now()])->save();
        }

        app(Notifier::class)->send(
            app(Notifier::class)->approvers('rate_inquiries.update', $inquiry->branch_id),
            'rate_request', 'Permintaan harga baru', $request->user()->name.' · '.$inquiry->routeLabel(), '/rate-inquiries/'.$inquiry->getKey(), $request->user()->getKey(),
        );

        return redirect()->route('rate-inquiries.show', $inquiry)->with('status', 'Permintaan harga dikirim ke tim pricing.');
    }

    public function show(Request $request, RateInquiry $inquiry): View
    {
        Gate::authorize('view', $inquiry);

        $inquiry->load(['customer', 'requester:id,name', 'answerer:id,name']);

        return view('rate-inquiries.show', [
            'inquiry' => $inquiry,
            'services' => OpportunityRequest::SERVICES,
            'canAnswer' => Gate::allows('answer', $inquiry) && $inquiry->status !== RateInquiryStatus::Closed,
            'canClose' => Gate::allows('close', $inquiry) && $inquiry->status !== RateInquiryStatus::Closed,
            'currencies' => Currency::active(),
            'canQuote' => $inquiry->status === RateInquiryStatus::Answered && $request->user()->can('quotations.create'),
        ]);
    }

    public function answer(Request $request, RateInquiry $inquiry, AnswerRateInquiry $action): RedirectResponse
    {
        Gate::authorize('answer', $inquiry);

        $currency = Currency::tryFrom((string) $request->input('currency', 'IDR')) ?? Currency::base();
        $request->merge(['currency' => $currency->value, 'answer_cost' => $currency->toMinor($request->input('answer_cost'))]);

        $data = $request->validate([
            'currency' => ['required', Rule::in(Currency::codes())],
            'answer_cost' => ['required', 'integer', 'min:1', 'max:1000000000000'],
            'answer_notes' => ['nullable', 'string', 'max:2000'],
            'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ], ['answer_cost.required' => 'Isi harga.', 'answer_cost.integer' => 'Harga harus berupa angka.']);

        try {
            $action->handle($inquiry, $request->user(), $currency, (int) $data['answer_cost'], $data['answer_notes'] ?? null, $data['valid_until'] ?? null);
        } catch (QuotationRuleException $e) {
            return back()->withErrors([$e->field ?? 'status' => $e->getMessage()]);
        }

        return back()->with('status', 'Harga dikirim ke sales.');
    }

    public function close(RateInquiry $inquiry): RedirectResponse
    {
        Gate::authorize('close', $inquiry);

        $inquiry->forceFill(['status' => RateInquiryStatus::Closed])->save();

        return back()->with('status', 'Permintaan ditutup.');
    }
}
