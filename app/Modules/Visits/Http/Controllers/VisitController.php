<?php

namespace App\Modules\Visits\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Models\Customer;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Pipeline\Http\Requests\OpportunityRequest;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Pipeline\Support\LeadAssigner;
use App\Modules\Visits\Actions\ScheduleVisit;
use App\Modules\Visits\Http\Requests\VisitRequest;
use App\Modules\Visits\Models\LocationCorrection;
use App\Modules\Visits\Models\Visit;
use App\Modules\Visits\Support\MonthlyReport;
use App\Modules\Visits\Support\VisitRuleException;
use App\Modules\Visits\Support\WeeklyPlan;
use App\Support\Enums\VisitApproval;
use App\Support\Enums\VisitReview;
use App\Support\Enums\VisitStatus;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class VisitController extends Controller
{
    public function index(Request $request, Access $access): View
    {
        Gate::authorize('viewAny', Visit::class);

        $validated = $request->validate(['tab' => ['nullable', 'in:today,upcoming,calendar,report,plan,approval,review,history'], 'month' => ['nullable', 'date_format:Y-m'], 'week' => ['nullable', 'regex:/^\d{4}-W\d{2}$/'], 'v' => ['nullable', 'integer']]);
        $user = $request->user();
        $canReview = $access->levelFor($user) !== AccessLevel::Own && $user->can('visits.approve');

        $tabs = ['today' => 'Hari ini', 'upcoming' => 'Mendatang', 'calendar' => 'Kalender'];
        if ($canReview) {
            $tabs += ['report' => 'Laporan', 'plan' => 'Rencana mingguan', 'approval' => 'Perlu persetujuan', 'review' => 'Perlu review'];
        }
        $tabs += ['history' => 'Riwayat'];

        $tab = $validated['tab'] ?? 'today';
        abort_unless(isset($tabs[$tab]), 404);

        $base = fn () => $access->scopeVisible(Visit::query(), $user, 'user_id');
        $startOfToday = CarbonImmutable::now()->startOfDay();
        $endOfToday = $startOfToday->endOfDay();

        $filters = [
            'today' => fn ($q) => $q->whereBetween('scheduled_at', [$startOfToday, $endOfToday])->where('status', '!=', VisitStatus::Cancelled->value)->orderBy('scheduled_at'),
            'upcoming' => fn ($q) => $q->where('scheduled_at', '>', $endOfToday)->where('status', VisitStatus::Planned->value)->orderBy('scheduled_at'),
            'approval' => fn ($q) => $q->where('approval', VisitApproval::Pending->value)->orderBy('scheduled_at'),
            'review' => fn ($q) => $q->where('review', VisitReview::Pending->value)->orderByDesc('scheduled_at'),
            'history' => fn ($q) => $q->whereIn('status', [VisitStatus::Done->value, VisitStatus::Cancelled->value])->orderByDesc('scheduled_at'),
        ];

        $counts = [];
        foreach (array_keys($filters) as $key) {
            if (isset($tabs[$key])) {
                $counts[$key] = $filters[$key]($base())->count();
            }
        }

        $extra = [];
        $visits = collect();

        if ($tab === 'report') {
            $month = CarbonImmutable::createFromFormat('Y-m-d', ($validated['month'] ?? $startOfToday->format('Y-m')).'-01')->startOfDay();
            $extra = ['month' => $month] + (new MonthlyReport)->build($base(), $month);
        } elseif ($tab === 'calendar') {
            $month = CarbonImmutable::createFromFormat('Y-m-d', ($validated['month'] ?? $startOfToday->format('Y-m')).'-01')->startOfDay();
            $gridStart = $month->startOfWeek();
            $gridEnd = $month->endOfMonth()->endOfWeek();
            $byDay = $base()->whereBetween('scheduled_at', [$gridStart, $gridEnd])->where('status', '!=', VisitStatus::Cancelled->value)
                ->with(['customer:id,name,deleted_at', 'user:id,name'])->orderBy('scheduled_at')->get()
                ->groupBy(fn (Visit $v) => $v->scheduled_at->format('Y-m-d'));
            $extra = ['month' => $month, 'gridStart' => $gridStart, 'gridEnd' => $gridEnd, 'byDay' => $byDay];
        } elseif ($tab === 'plan') {
            $start = WeeklyPlan::parseWeek($validated['week'] ?? null);
            $extra = ['weekStart' => $start, 'weekKey' => WeeklyPlan::weekKey($start), 'plans' => (new WeeklyPlan)->build($base(), $start)];
        } else {
            $visits = $filters[$tab]($base())
                ->with(['customer:id,name,city,deleted_at', 'user:id,name'])
                ->withCount('flags')
                ->limit(100)
                ->get();
        }

        $selected = null;
        if (isset($validated['v']) && ! in_array($tab, ['calendar', 'report', 'plan'], true)) {
            $selected = $base()->with(['customer:id,name,city,deleted_at', 'user:id,name', 'report', 'flags'])->find($validated['v']);
        }

        $monthStart = $startOfToday->startOfMonth();
        $kpi = [
            'today' => $counts['today'],
            'month_done' => $base()->where('status', VisitStatus::Done->value)->where('scheduled_at', '>=', $monthStart)->count(),
            'in_progress' => $base()->where('status', VisitStatus::InProgress->value)->count(),
            'flagged' => $base()->where('review', VisitReview::Pending->value)->count(),
        ];

        return view('visits.index', [
            'visits' => $visits,
            'tabs' => $tabs,
            'tab' => $tab,
            'counts' => $counts,
            'kpi' => $kpi,
            'selected' => $selected,
            'canPerform' => $selected ? Gate::allows('perform', $selected) : false,
            'extra' => $extra,
            'canReview' => $canReview,
            'canCreate' => $user->can('visits.create'),
            'pendingCorrections' => $canReview ? LocationCorrection::query()->where('status', 'pending')->count() : 0,
        ]);
    }

    public function create(Request $request, Access $access): View
    {
        Gate::authorize('create', Visit::class);

        $user = $request->user();
        $own = $access->levelFor($user) === AccessLevel::Own;

        $customers = Customer::query()->visibleTo($user)->orderBy('name')->limit(500)->get(['id', 'name', 'city']);
        $selected = $request->integer('customer_id') ?: null;

        return view('visits.create', [
            'customers' => $customers,
            'selected' => $selected,
            'opportunities' => Opportunity::query()
                ->when($own, fn ($q) => $q->where('owner_id', $user->getKey()))
                ->whereNotIn('stage', ['won', 'lost'])->orderByDesc('id')->limit(300)->get(['id', 'customer_id', 'title']),
            'assignees' => $own ? collect() : app(LeadAssigner::class)->candidates(),
            'needsApproval' => $own,
        ]);
    }

    public function store(VisitRequest $request, ScheduleVisit $schedule): RedirectResponse
    {
        Gate::authorize('create', Visit::class);

        $customer = Customer::query()->findOrFail($request->integer('customer_id'));
        Gate::authorize('view', $customer);

        try {
            $visit = $schedule->handle($request->user(), $customer, [
                'scheduled_at' => CarbonImmutable::parse($request->input('date').' '.$request->input('time'), config('app.timezone')),
                'purpose' => $request->input('purpose'),
                'user_id' => $request->input('user_id'),
                'opportunity_id' => $request->input('opportunity_id'),
            ]);
        } catch (VisitRuleException $e) {
            return back()->withInput()->withErrors([$e->field ?? 'customer_id' => $e->getMessage()]);
        }

        return redirect()->route('visits.show', $visit)->with('status', $visit->approval === VisitApproval::Approved
            ? 'Kunjungan dijadwalkan.'
            : 'Jadwal diajukan. Check-in bisa dilakukan setelah disetujui supervisor.');
    }

    public function show(Request $request, Visit $visit): View
    {
        Gate::authorize('view', $visit);

        $visit->load([
            'customer', 'user:id,name', 'opportunity:id,title', 'report', 'flags', 'gpsLogs', 'attachments',
        ]);

        $user = $request->user();

        $customer = $visit->customer;
        $map = $customer->lat !== null ? [
            'customer' => ['lat' => (float) $customer->lat, 'lng' => (float) $customer->lng],
            'radius' => (int) config('crm.visits.radius_m'),
            'points' => $visit->gpsLogs->map(fn ($l) => [
                'lat' => $l->lat, 'lng' => $l->lng, 'accuracy' => $l->accuracy_m, 'accepted' => $l->accepted,
                'label' => ($l->kind === 'in' ? 'Check-in' : 'Check-out').($l->distance_m !== null ? ' · '.$l->distance_m.' m' : ''),
            ])->values()->all(),
        ] : null;

        return view('visits.show', [
            'map' => $map,
            'integrity' => $visit->checked_in_at ? $this->integrity($visit) : [],
            'visit' => $visit,
            'radius' => (int) config('crm.visits.radius_m'),
            'canDecide' => Gate::allows('decide', $visit),
            'canPerform' => Gate::allows('perform', $visit),
            'canRequestLocation' => $user->can('visits.create') && Gate::allows('view', $visit->customer),
            'services' => OpportunityRequest::SERVICES,
            'pendingCorrection' => LocationCorrection::query()->where('customer_id', $visit->customer_id)->where('status', 'pending')->first(),
        ]);
    }

    /**
     * Ubin pemeriksaan integritas: tiap aturan sistem jadi satu ubin OK / Ditandai.
     *
     * @return list<array{label: string, value: string, flag: ?string}>
     */
    private function integrity(Visit $visit): array
    {
        $flags = $visit->flags->keyBy(fn ($f) => $f->rule->value);
        $in = $visit->gpsLogs->firstWhere('kind', 'in');
        $out = $visit->gpsLogs->firstWhere('kind', 'out');
        $minutes = $visit->checked_out_at ? (int) $visit->checked_in_at->diffInMinutes($visit->checked_out_at, true) : null;

        $tile = fn (string $label, string $value, string $rule) => ['label' => $label, 'value' => $value, 'flag' => $flags->get($rule)?->detail];

        return [
            $tile('Jarak check-in', $in?->distance_m !== null ? $in->distance_m.' m dari customer (maks. '.config('crm.visits.radius_m').' m)' : '—', 'out_of_radius'),
            $tile('Akurasi GPS', $in?->accuracy_m !== null ? '±'.$in->accuracy_m.' m' : '—', 'low_accuracy'),
            $tile('Foto lokasi', 'Diambil lewat kamera', 'stale_photo'),
            $tile('Kecepatan perjalanan', 'Dari kunjungan sebelumnya', 'impossible_travel'),
            $tile('Jam perangkat', 'Selisih dengan server', 'clock_skew'),
            $tile('Durasi kunjungan', $minutes !== null ? $minutes.' menit (min. '.config('crm.visits.min_duration_minutes').')' : 'Belum check-out', 'short_visit'),
        ];
    }
}
