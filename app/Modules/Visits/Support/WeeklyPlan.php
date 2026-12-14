<?php

namespace App\Modules\Visits\Support;

use App\Models\User;
use App\Modules\Visits\Models\Visit;
use App\Support\Enums\VisitApproval;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Rencana mingguan = kunjungan terjadwal sales dalam satu minggu ISO, dikelompokkan per sales.
 * Tidak ada tabel sendiri: status gabungan dihitung dari persetujuan tiap kunjungan.
 */
final class WeeklyPlan
{
    public static function parseWeek(?string $week): CarbonImmutable
    {
        if ($week !== null && preg_match('/^(\d{4})-W(\d{2})$/', $week, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 53) {
            return CarbonImmutable::now()->setISODate((int) $m[1], (int) $m[2])->startOfWeek();
        }

        return CarbonImmutable::now()->startOfWeek();
    }

    public static function weekKey(CarbonImmutable $start): string
    {
        return $start->format('o-\WW');
    }

    /**
     * @param  Builder<Visit>  $visible  kueri kunjungan yang sudah dibatasi akses pengguna
     * @return Collection<int, array{user: User, days: array<int, int>, total: int, pending: int, approved: int, rejected: int, status: string, pending_ids: list<int>}>
     */
    public function build(Builder $visible, CarbonImmutable $start): Collection
    {
        $visits = $visible->clone()
            ->whereBetween('scheduled_at', [$start, $start->endOfWeek()])
            ->with('user:id,name')
            ->orderBy('scheduled_at')
            ->get();

        return $visits->groupBy('user_id')->map(function (Collection $rows) use ($start): array {
            $days = array_fill(0, 7, 0);
            foreach ($rows as $v) {
                $days[(int) $start->diffInDays($v->scheduled_at->startOfDay())]++;
            }

            $pending = $rows->where('approval', VisitApproval::Pending);
            $approved = $rows->where('approval', VisitApproval::Approved)->count();
            $rejected = $rows->where('approval', VisitApproval::Rejected)->count();

            return [
                'user' => $rows->first()->user,
                'days' => $days,
                'total' => $rows->count(),
                'pending' => $pending->count(),
                'approved' => $approved,
                'rejected' => $rejected,
                'status' => $pending->isNotEmpty() ? 'pending' : ($approved > 0 ? 'approved' : 'rejected'),
                'pending_ids' => $pending->pluck('id')->map(fn ($id) => (int) $id)->all(),
            ];
        })->sortBy(fn (array $r) => $r['user']->name)->values();
    }
}
