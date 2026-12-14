<?php

namespace App\Modules\Tickets\Support;

use App\Modules\Tickets\Models\Ticket;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Laporan tiket IT: volume, status, waktu respons, durasi pengerjaan, waktu terkendala, dan daftar kendala.
 * Tiket dihitung berdasarkan tanggal dibuat. Rata-rata durasi hanya dari tiket yang sudah selesai.
 */
final class TicketReport
{
    /**
     * @param  Builder<Ticket>  $visible
     * @param  array{assignee?: ?int, category?: ?string, status?: ?string, priority?: ?string, branch?: ?int}  $filters
     * @return array<string, mixed>
     */
    public function build(Builder $visible, CarbonImmutable $from, CarbonImmutable $to, array $filters = []): array
    {
        $tickets = $visible->clone()
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->when($filters['assignee'] ?? null, fn ($q, $v) => $q->where('assignee_id', $v))
            ->when($filters['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['priority'] ?? null, fn ($q, $v) => $q->where('priority', $v))
            ->when($filters['branch'] ?? null, fn ($q, $v) => $q->where('branch_id', $v))
            ->with(['assignee:id,name', 'requester:id,name', 'branch', 'visitBranch', 'company:id,code,name', 'events.user:id,name'])
            ->orderBy('id')->get();

        $byCategory = $tickets->groupBy('category')->map(fn ($set, $k) => ['name' => Ticket::CATEGORIES[$k] ?? $k] + $this->metrics($set))->sortByDesc('tickets')->values();
        $byPriority = collect(Ticket::PRIORITIES)->map(fn ($label, $k) => ['name' => $label] + $this->metrics($tickets->where('priority', $k)))->filter(fn ($r) => $r['tickets'] > 0)->values();
        $byBranch = $tickets->groupBy(fn ($t) => $t->branch?->name ?? 'Tanpa cabang')->map(fn ($set, $name) => ['name' => $name] + $this->metrics($set))->sortBy('name')->values();
        $byAssignee = $tickets->whereNotNull('assignee_id')->groupBy('assignee_id')->map(fn ($set) => ['name' => $set->first()->assignee->name] + $this->metrics($set))->sortByDesc('tickets')->values();

        $byCompany = $tickets->groupBy('company_id')->map(fn ($set) => ['name' => $set->first()->company?->name ?? '—'] + $this->metrics($set))->sortBy('name')->values();
        $byVisitBranch = $tickets->where('onsite', true)->groupBy(fn ($t) => $t->visitBranch?->name ?? 'Cabang dihapus')->map(fn ($set, $name) => ['name' => $name] + $this->metrics($set))->sortBy('name')->values();

        return [
            'byVisitBranch' => $byVisitBranch, 'byCompany' => $byCompany,
            'total' => $this->metrics($tickets), 'byCategory' => $byCategory, 'byPriority' => $byPriority, 'byBranch' => $byBranch, 'byAssignee' => $byAssignee,
            'blockers' => $this->blockers($tickets), 'tickets' => $tickets,
        ];
    }

    /**
     * @param  Collection<int, Ticket>  $set
     * @return array<string, int|float|null>
     */
    private function metrics(Collection $set): array
    {
        $resolved = $set->where('status', 'resolved');
        $active = $set->where('status', '!=', 'cancelled');
        $respEligible = $active->filter(fn (Ticket $t) => $t->started_at || now()->gt($t->responseDueAt()));
        $resEligible = $active->filter(fn (Ticket $t) => $t->resolved_at || now()->gt($t->resolveDueAt()));
        $pct = fn (Collection $all, Collection $bad): ?int => $all->isEmpty() ? null : (int) round(($all->count() - $bad->count()) / $all->count() * 100);
        $avg = fn (Collection $c): ?int => $c->isEmpty() ? null : (int) round($c->avg());

        return [
            'tickets' => $set->count(),
            'open' => $set->where('status', 'open')->count(),
            'in_progress' => $set->where('status', 'in_progress')->count(),
            'blocked' => $set->where('status', 'blocked')->count(),
            'resolved' => $resolved->count(),
            'cancelled' => $set->where('status', 'cancelled')->count(),
            'resolved_pct' => $set->where('status', '!=', 'cancelled')->isEmpty() ? null : (int) round($resolved->count() / $set->where('status', '!=', 'cancelled')->count() * 100),
            'avg_response' => $avg($set->map(fn (Ticket $t) => $t->responseSeconds())->filter(fn ($v) => $v !== null)),
            'avg_work' => $avg($resolved->map(fn (Ticket $t) => $t->work_seconds)),
            'avg_total' => $avg($resolved->map(fn (Ticket $t) => $t->totalSeconds())->filter(fn ($v) => $v !== null)),
            'work_seconds' => (int) $set->sum(fn (Ticket $t) => $t->workSeconds()),
            'blocked_seconds' => (int) $set->sum(fn (Ticket $t) => $t->blockedSeconds()),
            'with_blockers' => $set->where('block_count', '>', 0)->count(),
            'onsite' => $set->where('onsite', true)->count(),
            'sla_response_pct' => $pct($respEligible, $respEligible->filter(fn (Ticket $t) => $t->responseBreached())),
            'sla_resolve_pct' => $pct($resEligible, $resEligible->filter(fn (Ticket $t) => $t->resolveBreached())),
            'sla_breached_open' => $set->filter(fn (Ticket $t) => $t->slaBreached())->count(),
            'reopened' => $set->where('reopen_count', '>', 0)->count(),
            'avg_travel' => $avg($set->where('onsite', true)->map(fn (Ticket $t) => $t->travelSeconds())->filter(fn ($v) => $v !== null)),
        ];
    }

    /**
     * Setiap kendala: tiket, staf IT, alasan, mulai, dan lama (sampai dilanjutkan, selesai, batal, atau sekarang).
     *
     * @param  Collection<int, Ticket>  $tickets
     * @return Collection<int, array{ticket: Ticket, user: string, reason: ?string, at: Carbon, seconds: int, ongoing: bool}>
     */
    private function blockers(Collection $tickets): Collection
    {
        return $tickets->flatMap(function (Ticket $t): array {
            $events = $t->events->values();
            $out = [];

            foreach ($events as $i => $e) {
                if ($e->type !== 'blocked') {
                    continue;
                }

                $end = $events->slice($i + 1)->first(fn ($n) => in_array($n->type, ['resumed', 'resolved', 'cancelled'], true));
                $until = $end?->occurred_at ?? now();
                $out[] = ['ticket' => $t, 'user' => $e->user?->name ?? '—', 'reason' => $e->note, 'at' => $e->occurred_at, 'seconds' => max(0, (int) $e->occurred_at->diffInSeconds($until, true)), 'ongoing' => $end === null];
            }

            return $out;
        })->sortBy('at')->values();
    }
}
