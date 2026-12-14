<?php

namespace App\Modules\Analytics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Analytics\Support\Metrics;
use App\Modules\Analytics\Support\Period;
use App\Modules\Organization\Support\Access;
use App\Modules\Pipeline\Models\Opportunity;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Analisis menang/kalah: alasan kalah, win rate per sumber dan per sales, lama siklus penjualan.
 */
class WinLossController extends Controller
{
    public function __invoke(Request $request, Access $access, Metrics $metrics): View
    {
        abort_unless($request->user()->can('win_loss.view'), 403);

        $filters = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $period = Period::range($filters['from'] ?? null, $filters['to'] ?? null);
        $user = $request->user();

        $closed = $access->scopeVisible(Opportunity::query(), $user)
            ->whereIn('stage', ['won', 'lost'])->whereBetween('closed_at', [$period->from, $period->to])
            ->with(['lostReason:id,name', 'owner:id,name'])->get(['id', 'owner_id', 'stage', 'est_value_idr', 'lost_reason_id', 'created_at', 'closed_at']);

        $won = $closed->where('stage.value', 'won');
        $lost = $closed->where('stage.value', 'lost');

        $reasons = $lost->groupBy(fn ($o) => $o->lostReason?->name ?? 'Tanpa alasan')->map(fn ($g, $name) => [
            'name' => $name, 'count' => $g->count(), 'value' => (int) $g->sum('est_value_idr'),
        ])->sortByDesc('count')->values();

        $bySales = $closed->groupBy(fn ($o) => $o->owner?->name ?? 'Tanpa sales')->map(function ($g, $name): array {
            $w = $g->where('stage.value', 'won');
            $l = $g->where('stage.value', 'lost')->count();

            return [
                'name' => $name, 'won' => $w->count(), 'lost' => $l, 'revenue' => (int) $w->sum('est_value_idr'),
                'win_rate' => ($w->count() + $l) > 0 ? round($w->count() / ($w->count() + $l) * 100, 1) : null,
                'cycle_days' => $w->isEmpty() ? null : round($w->avg(fn ($o) => $o->created_at->diffInDays($o->closed_at, true)), 1),
            ];
        })->sortByDesc('revenue')->values();

        return view('analytics.win-loss', [
            'period' => $period,
            'from' => $period->from->format('Y-m-d'),
            'to' => $period->to->format('Y-m-d'),
            'won' => $won->count(),
            'lost' => $lost->count(),
            'winRate' => $closed->isEmpty() ? null : round($won->count() / $closed->count() * 100, 1),
            'avgCycle' => $won->isEmpty() ? null : round($won->avg(fn ($o) => $o->created_at->diffInDays($o->closed_at, true)), 1),
            'avgDeal' => $won->isEmpty() ? null : (int) round($won->avg('est_value_idr')),
            'reasons' => $reasons,
            'bySales' => $bySales,
            'sources' => $metrics->sources($user, $period),
        ]);
    }
}
