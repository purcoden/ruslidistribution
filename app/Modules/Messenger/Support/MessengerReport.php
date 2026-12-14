<?php

namespace App\Modules\Messenger\Support;

use App\Modules\Messenger\Models\MessengerStop;
use App\Modules\Messenger\Models\MessengerTask;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Laporan pengantaran: volume, ketepatan waktu, dan durasi (di lokasi, antar tujuan, kembali ke kantor, respons).
 * Dihitung dari checkpoint yang tercatat; tugas yang belum selesai tidak ikut hitungan durasi.
 */
final class MessengerReport
{
    /**
     * @param  Builder<MessengerTask>  $visible
     * @param  array{assignee?: ?int, branch?: ?int, kind?: ?string}  $filters
     * @return array<string, mixed>
     */
    public function build(Builder $visible, CarbonImmutable $from, CarbonImmutable $to, array $filters = []): array
    {
        $tasks = $visible->clone()
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->when($filters['assignee'] ?? null, fn ($q, $a) => $q->where('assignee_id', $a))
            ->when($filters['branch'] ?? null, fn ($q, $b) => $q->where('branch_id', $b))
            ->when($filters['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->with(['stops', 'assignee:id,name', 'branch'])->get();

        $metrics = fn (Collection $set): array => $this->metrics($set);

        $byMessenger = $tasks->whereNotNull('assignee_id')->groupBy('assignee_id')->map(fn ($set) => ['name' => $set->first()->assignee->name] + $metrics($set))->sortByDesc('tasks')->values();
        $byKind = $tasks->groupBy('kind')->map(fn ($set, $kind) => ['name' => MessengerTask::KINDS[$kind] ?? $kind] + $metrics($set))->values();
        $byBranch = $tasks->groupBy(fn ($t) => $t->branch?->name ?? 'Tanpa cabang')->map(fn ($set, $name) => ['name' => $name] + $metrics($set))->sortBy('name')->values();

        $late = $tasks->filter(fn (MessengerTask $t) => $this->isLate($t))->sortBy('due_at')->values();
        $failed = $tasks->flatMap(fn (MessengerTask $t) => $t->stops->where('status', 'failed')->map(fn (MessengerStop $s) => ['task' => $t, 'stop' => $s]))->values();

        return ['total' => $metrics($tasks), 'byMessenger' => $byMessenger, 'byKind' => $byKind, 'byBranch' => $byBranch, 'late' => $late, 'failed' => $failed, 'tasks' => $tasks];
    }

    /** Selesai (atau masih berjalan) melewati tenggat. */
    public function isLate(MessengerTask $t): bool
    {
        if ($t->due_at === null || $t->status === 'cancelled') {
            return false;
        }

        $last = $t->stops->whereIn('status', ['done', 'failed'])->max('finished_at');

        return $last !== null ? $last->gt($t->due_at) : $t->due_at->isPast();
    }

    /**
     * @param  Collection<int, MessengerTask>  $set
     * @return array<string, int|float|null>
     */
    private function metrics(Collection $set): array
    {
        $active = $set->where('status', '!=', 'cancelled');
        $stops = $active->flatMap->stops;
        $withDue = $active->filter(fn (MessengerTask $t) => $t->due_at !== null && $t->stops->every(fn ($s) => in_array($s->status, ['done', 'failed'], true)) && $t->stops->isNotEmpty());

        $atLocation = $stops->where('status', 'done')->filter(fn ($s) => $s->arrived_at && $s->finished_at)->map(fn ($s) => $s->arrived_at->diffInMinutes($s->finished_at, true));
        $between = $active->flatMap(function (MessengerTask $t): array {
            $ordered = $t->stops->filter(fn ($s) => $s->arrived_at)->sortBy('arrived_at')->values();
            $out = [];

            foreach ($ordered as $i => $s) {
                $prev = $ordered[$i - 1] ?? null;

                if ($prev?->finished_at && $s->arrived_at->gte($prev->finished_at)) {
                    $out[] = $prev->finished_at->diffInMinutes($s->arrived_at, true);
                }
            }

            return $out;
        });
        $back = $active->filter(fn (MessengerTask $t) => $t->returned_at)->map(fn (MessengerTask $t) => ($last = $t->stops->max('finished_at')) ? $last->diffInMinutes($t->returned_at, true) : null)->filter(fn ($v) => $v !== null);
        $response = $active->filter(fn (MessengerTask $t) => $t->assigned_at && $t->started_at)->map(fn (MessengerTask $t) => $t->assigned_at->diffInMinutes($t->started_at, true));

        $avg = fn (Collection $c): ?int => $c->isEmpty() ? null : (int) round($c->avg());

        return [
            'tasks' => $set->count(),
            'completed' => $set->where('status', 'completed')->count(),
            'cancelled' => $set->where('status', 'cancelled')->count(),
            'open' => $set->whereIn('status', ['requested', 'assigned', 'in_progress'])->count(),
            'stops_done' => $stops->where('status', 'done')->count(),
            'stops_failed' => $stops->where('status', 'failed')->count(),
            'on_time_pct' => $withDue->isEmpty() ? null : (int) round($withDue->filter(fn (MessengerTask $t) => ! $this->isLate($t))->count() / $withDue->count() * 100),
            'avg_at_location' => $avg($atLocation),
            'avg_between' => $avg($between),
            'avg_return' => $avg($back),
            'avg_response' => $avg($response),
            'proof_incomplete' => $stops->where('proof_incomplete', true)->count(),
        ];
    }
}
