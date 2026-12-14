<?php

namespace App\Modules\Visits\Support;

use App\Modules\Visits\Models\Visit;
use App\Support\Enums\VisitReview;
use App\Support\Enums\VisitStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Laporan kunjungan sebulan per sales: realisasi, temuan integritas, durasi, dan hasil kunjungan.
 */
final class MonthlyReport
{
    /**
     * @param  Builder<Visit>  $visible  kueri yang sudah dibatasi akses pengguna
     * @return array{rows: Collection<int, array<string, mixed>>, total: array<string, int|float|null>}
     */
    public function build(Builder $visible, CarbonImmutable $month): array
    {
        $visits = $visible->clone()
            ->whereBetween('scheduled_at', [$month->startOfMonth(), $month->endOfMonth()])
            ->with(['user:id,name', 'report:id,visit_id,outcome,wants_quotation,needs_special_rate'])
            ->withCount('flags')
            ->get();

        $rows = $visits->groupBy('user_id')->map(function (Collection $v): array {
            $done = $v->where('status', VisitStatus::Done);
            $minutes = $done->filter(fn (Visit $x) => $x->checked_in_at && $x->checked_out_at)->map(fn (Visit $x) => $x->checked_in_at->diffInMinutes($x->checked_out_at, true));
            $reports = $done->pluck('report')->filter();
            $back = $done->filter(fn (Visit $x) => $x->checked_out_at && $x->returned_office_at)->map(fn (Visit $x) => $x->checked_out_at->diffInMinutes($x->returned_office_at, true));

            return [
                'name' => $v->first()->user->name,
                'planned' => $v->where('status', '!=', VisitStatus::Cancelled)->count(),
                'done' => $done->count(),
                'cancelled' => $v->where('status', VisitStatus::Cancelled)->count(),
                'flagged' => $v->filter(fn (Visit $x) => $x->flags_count > 0)->count(),
                'rejected' => $v->where('review', VisitReview::Rejected)->count(),
                'avg_minutes' => $minutes->isEmpty() ? null : (int) round($minutes->avg()),
                'avg_return' => $back->isEmpty() ? null : (int) round($back->avg()),
                'interested' => $reports->filter(fn ($r) => $r->outcome->value === 'interested')->count(),
                'follow_up' => $reports->filter(fn ($r) => $r->outcome->value === 'need_follow_up')->count(),
                'quotation' => $reports->where('wants_quotation', true)->count(),
            ];
        })->sortByDesc('done')->values();

        $sum = fn (string $k) => (int) $rows->sum($k);
        $withAvg = $rows->whereNotNull('avg_minutes');
        $withReturn = $rows->whereNotNull('avg_return');

        return [
            'rows' => $rows,
            'total' => [
                'planned' => $sum('planned'), 'done' => $sum('done'), 'cancelled' => $sum('cancelled'), 'flagged' => $sum('flagged'),
                'rejected' => $sum('rejected'), 'interested' => $sum('interested'), 'follow_up' => $sum('follow_up'), 'quotation' => $sum('quotation'),
                'avg_minutes' => $withAvg->isEmpty() ? null : (int) round($withAvg->avg('avg_minutes')),
                'avg_return' => $withReturn->isEmpty() ? null : (int) round($withReturn->avg('avg_return')),
            ],
        ];
    }
}
