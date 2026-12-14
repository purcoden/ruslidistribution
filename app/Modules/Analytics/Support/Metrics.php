<?php

namespace App\Modules\Analytics\Support;

use App\Models\User;
use App\Modules\Analytics\Models\Target;
use App\Modules\Customers\Models\Customer;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Pipeline\Models\LeadSource;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Tasks\Models\Task;
use App\Modules\Visits\Models\Visit;
use App\Support\Enums\OpportunityStage;
use App\Support\Enums\TargetMetric;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Semua angka dashboard, target, dan analisis. Setiap kueri dibatasi cakupan pengguna (Access)
 * dan perusahaan aktif; pengelompokan dilakukan di database, pembulatan di PHP.
 */
final class Metrics
{
    public function __construct(private readonly Access $access) {}

    /**
     * Pencapaian per sales per metrik pada periode.
     *
     * @return array<int, array<string, int>> [user_id => [metric => nilai]]
     */
    public function actualsByUser(User $viewer, Period $period): array
    {
        $out = [];
        $put = function (TargetMetric $metric, iterable $rows) use (&$out): void {
            foreach ($rows as $userId => $value) {
                $out[(int) $userId][$metric->value] = (int) $value;
            }
        };

        $put(TargetMetric::Revenue, $this->access->scopeVisible(Opportunity::query(), $viewer)
            ->where('stage', OpportunityStage::Won->value)->whereBetween('closed_at', [$period->from, $period->to])
            ->whereNotNull('owner_id')->groupBy('owner_id')->selectRaw('owner_id, sum(est_value_idr) as v')->pluck('v', 'owner_id'));

        $put(TargetMetric::NewCustomers, $this->access->scopeVisible(Customer::query(), $viewer)
            ->whereBetween('created_at', [$period->from, $period->to])->whereNotNull('owner_id')
            ->groupBy('owner_id')->selectRaw('owner_id, count(*) as v')->pluck('v', 'owner_id'));

        $put(TargetMetric::Visits, $this->access->scopeVisible(Visit::query(), $viewer, 'user_id')
            ->where('status', 'done')->where('review', '!=', 'rejected')->whereBetween('checked_out_at', [$period->from, $period->to])
            ->groupBy('user_id')->selectRaw('user_id, count(*) as v')->pluck('v', 'user_id'));

        $put(TargetMetric::Quotations, $this->access->scopeVisible(Quotation::query(), $viewer)
            ->whereNotNull('sent_at')->whereBetween('sent_at', [$period->from, $period->to])
            ->groupBy('owner_id')->selectRaw('owner_id, count(*) as v')->pluck('v', 'owner_id'));

        return $out;
    }

    /**
     * Target bulan ini per sales.
     *
     * @return array<int, array<string, int>> [user_id => [metric => target]]
     */
    public function targetsByUser(CarbonImmutable $month): array
    {
        $out = [];

        foreach (Target::query()->whereDate('month', $month->startOfMonth()->toDateString())->get() as $t) {
            $out[$t->user_id][$t->metric->value] = $t->value;
        }

        return $out;
    }

    /**
     * Ringkasan dashboard untuk satu periode.
     *
     * @return array<string, mixed>
     */
    public function summary(User $viewer, Period $period): array
    {
        $opps = fn () => $this->access->scopeVisible(Opportunity::query(), $viewer);

        $won = $opps()->where('stage', 'won')->whereBetween('closed_at', [$period->from, $period->to]);
        $wonCount = (clone $won)->count();
        $revenue = (int) (clone $won)->sum('est_value_idr');
        $lostCount = $opps()->where('stage', 'lost')->whereBetween('closed_at', [$period->from, $period->to])->count();

        $open = $opps()->whereNotIn('stage', ['won', 'lost']);
        $byStage = (clone $open)->groupBy('stage')->selectRaw('stage, count(*) as n, sum(est_value_idr) as v')->get()->keyBy('stage');

        $actual = $this->actualsByUser($viewer, $period);
        $totals = [];
        foreach (TargetMetric::cases() as $metric) {
            $totals[$metric->value] = (int) collect($actual)->sum(fn ($row) => $row[$metric->value] ?? 0);
        }

        $targets = $this->targetsByUser($period->from);
        $visibleIds = $this->access->levelFor($viewer) === AccessLevel::Own ? [$viewer->getKey()] : null;
        $targetTotals = [];
        foreach (TargetMetric::cases() as $metric) {
            $targetTotals[$metric->value] = (int) collect($targets)
                ->filter(fn ($row, $uid) => $visibleIds === null || in_array($uid, $visibleIds, true))
                ->sum(fn ($row) => $row[$metric->value] ?? 0);
        }

        return [
            'revenue' => $revenue,
            'won' => $wonCount,
            'lost' => $lostCount,
            'win_rate' => ($wonCount + $lostCount) > 0 ? round($wonCount / ($wonCount + $lostCount) * 100, 1) : null,
            'new_leads' => $opps()->whereBetween('created_at', [$period->from, $period->to])->count(),
            'open_count' => (int) $byStage->sum('n'),
            'open_value' => (int) $byStage->sum('v'),
            'funnel' => collect(OpportunityStage::open())->map(fn (OpportunityStage $s) => [
                'stage' => $s, 'count' => (int) ($byStage[$s->value]->n ?? 0), 'value' => (int) ($byStage[$s->value]->v ?? 0),
            ])->all(),
            'totals' => $totals,
            'targets' => $targetTotals,
            'overdue_tasks' => Task::query()->open()->where('due_at', '<', CarbonImmutable::now()->startOfDay())
                ->when($this->access->levelFor($viewer) === AccessLevel::Own, fn ($q) => $q->where('assignee_id', $viewer->getKey()))->count(),
        ];
    }

    /**
     * Omzet won per bulan, n bulan terakhir (urut lama ke baru).
     *
     * @return list<array{month: CarbonImmutable, revenue: int, won: int}>
     */
    public function trend(User $viewer, int $months = 6): array
    {
        $end = CarbonImmutable::now()->endOfMonth();
        $start = $end->subMonths($months - 1)->startOfMonth();

        $rows = $this->access->scopeVisible(Opportunity::query(), $viewer)
            ->where('stage', 'won')->whereBetween('closed_at', [$start, $end])->get(['closed_at', 'est_value_idr']);

        $out = [];
        for ($i = 0; $i < $months; $i++) {
            $m = $start->addMonths($i);
            $bucket = $rows->filter(fn ($r) => $r->closed_at->isSameMonth($m));
            $out[] = ['month' => $m, 'revenue' => (int) $bucket->sum('est_value_idr'), 'won' => $bucket->count()];
        }

        return $out;
    }

    /**
     * Kinerja per sumber lead: lead masuk, won, win rate, omzet (berdasarkan tanggal lead dibuat).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function sources(User $viewer, Period $period): Collection
    {
        $rows = $this->access->scopeVisible(Opportunity::query(), $viewer)
            ->whereBetween('created_at', [$period->from, $period->to])
            ->groupBy('source_id', 'stage')->selectRaw('source_id, stage, count(*) as n, sum(est_value_idr) as v')->get();

        $names = LeadSource::query()->pluck('name', 'id');

        return $rows->groupBy(fn ($r) => $r->source_id ?? 0)->map(function (Collection $g, $id) use ($names): array {
            $leads = (int) $g->sum('n');
            $won = (int) $g->where('stage', 'won')->sum('n');
            $lost = (int) $g->where('stage', 'lost')->sum('n');

            return [
                'name' => $id ? ($names[$id] ?? '—') : 'Tanpa sumber',
                'leads' => $leads,
                'won' => $won,
                'lost' => $lost,
                'win_rate' => ($won + $lost) > 0 ? round($won / ($won + $lost) * 100, 1) : null,
                'revenue' => (int) $g->where('stage', 'won')->sum('v'),
            ];
        })->sortByDesc('leads')->values();
    }
}
