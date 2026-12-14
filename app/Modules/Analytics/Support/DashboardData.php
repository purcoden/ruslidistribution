<?php

namespace App\Modules\Analytics\Support;

use App\Models\User;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignRecipient;
use App\Modules\Campaigns\Models\WaMessage;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Tasks\Models\Task;
use App\Modules\Visits\Models\LocationCorrection;
use App\Modules\Visits\Models\Visit;
use App\Support\CompanyContext;
use App\Support\Enums\OpportunityStage;
use App\Support\Enums\TargetMetric;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Potongan data dashboard (desktop dan beranda mobile). Semua dibatasi cakupan pengguna di perusahaan aktif.
 */
final class DashboardData
{
    public function __construct(
        private readonly Access $access,
        private readonly Metrics $metrics,
        private readonly CompanyContext $context,
    ) {}

    /**
     * Kartu atas: total lead, prospek aktif, quotation terkirim, closing rate, nilai pipeline.
     *
     * @return array<string, mixed>
     */
    public function kpis(User $user, Period $period): array
    {
        $opps = fn () => $this->access->scopeVisible(Opportunity::query(), $user);
        $won = $opps()->where('stage', 'won')->whereBetween('closed_at', [$period->from, $period->to])->count();
        $lost = $opps()->where('stage', 'lost')->whereBetween('closed_at', [$period->from, $period->to])->count();
        $quotations = fn () => $this->access->scopeVisible(Quotation::query(), $user);

        return [
            'total_leads' => $opps()->count(),
            'active' => $opps()->whereNotIn('stage', ['won', 'lost'])->count(),
            'quotations_sent' => $quotations()->whereNotNull('sent_at')->whereBetween('sent_at', [$period->from, $period->to])->count(),
            'quotations_pending' => $quotations()->where('status', 'pending_approval')->count(),
            'closing_rate' => ($won + $lost) > 0 ? round($won / ($won + $lost) * 100, 1) : null,
            'won' => $won,
            'closed' => $won + $lost,
            'pipeline_value' => (int) $opps()->whereIn('stage', ['visit_scheduled', 'quotation_sent', 'negotiation'])->sum('est_value_idr'),
        ];
    }

    /**
     * Kunjungan terverifikasi per hari, n hari terakhir (lama ke baru).
     *
     * @return list<array{day: CarbonImmutable, count: int}>
     */
    public function visitsPerDay(User $user, int $days = 14): array
    {
        $end = CarbonImmutable::now()->endOfDay();
        $start = $end->subDays($days - 1)->startOfDay();

        $rows = $this->access->scopeVisible(Visit::query(), $user, 'user_id')->where('status', 'done')->where('review', '!=', 'rejected')
            ->whereBetween('checked_out_at', [$start, $end])->get(['checked_out_at']);

        return collect(range(0, $days - 1))->map(fn ($i) => [
            'day' => $start->addDays($i),
            'count' => $rows->filter(fn ($v) => $v->checked_out_at->isSameDay($start->addDays($i)))->count(),
        ])->all();
    }

    /**
     * Jumlah opportunity per tahap (semua tahap).
     *
     * @return list<array{stage: OpportunityStage, count: int}>
     */
    public function stages(User $user): array
    {
        $counts = $this->access->scopeVisible(Opportunity::query(), $user)->groupBy('stage')->selectRaw('stage, count(*) as n')->pluck('n', 'stage');

        return collect(OpportunityStage::cases())->map(fn (OpportunityStage $s) => ['stage' => $s, 'count' => (int) ($counts[$s->value] ?? 0)])->all();
    }

    /**
     * Campaign terbaru dengan angka terkirim/dibuka/dibalas.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function campaigns(User $user, int $limit = 4): Collection
    {
        $campaigns = $this->access->scopeVisible(Campaign::query(), $user)->whereNotIn('status', ['draft', 'cancelled'])->latest('id')->limit($limit)->get();

        return $campaigns->map(function (Campaign $c): array {
            $counts = $c->recipients()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
            $sum = fn (array $keys) => (int) collect($keys)->sum(fn ($k) => $counts[$k] ?? 0);
            $total = (int) $counts->sum();
            $sent = $sum(['sent', 'delivered', 'read', 'replied']);
            $read = $sum(['read', 'replied']);
            $replied = $sum(['replied']);

            return [
                'campaign' => $c, 'total' => $total, 'sent' => $sent, 'read' => $read, 'replied' => $replied,
                'sent_pct' => $total > 0 ? round($sent / $total * 100) : 0,
                'read_pct' => $sent > 0 ? round($read / $sent * 100, 1) : 0,
                'replied_pct' => $sent > 0 ? round($replied / $sent * 100, 1) : 0,
            ];
        });
    }

    /**
     * Antrean "Menunggu persetujuan Anda": quotation, jadwal kunjungan, lokasi customer, campaign.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function approvals(User $user): Collection
    {
        if ($this->access->levelFor($user) === AccessLevel::Own) {
            return collect();
        }

        $items = collect();

        if ($user->can('quotations.approve')) {
            Quotation::query()->where('status', 'pending_approval')->with('customer:id,name,deleted_at')->latest('updated_at')->limit(5)->get()
                ->filter(fn ($q) => $user->can('approve', $q))->each(fn (Quotation $q) => $items->push([
                    'type' => 'Quotation', 'tone' => 'amber', 'at' => $q->updated_at, 'title' => $q->number.' · '.$q->customer->name,
                    'detail' => 'Margin '.$q->margin_pct.'% di bawah batas minimum. Diajukan '.optional($q->owner()->first())->name.'.',
                    'review' => route('quotations.show', $q), 'approve' => route('quotations.approval', $q), 'method' => 'PATCH',
                ]));
        }

        if ($user->can('visits.approve')) {
            Visit::query()->where('approval', 'pending')->with(['customer:id,name,deleted_at', 'user:id,name'])->latest('updated_at')->limit(5)->get()
                ->filter(fn ($v) => $user->can('decide', $v))->each(fn (Visit $v) => $items->push([
                    'type' => 'Rencana kunjungan', 'tone' => 'amber', 'at' => $v->updated_at, 'title' => $v->customer->name,
                    'detail' => $v->user->name.' · '.$v->scheduled_at->translatedFormat('j M H.i').' · '.$v->purpose,
                    'review' => route('visits.show', $v), 'approve' => route('visits.approval', $v), 'method' => 'PATCH',
                ]));

            LocationCorrection::query()->where('status', 'pending')->with(['customer', 'requester:id,name'])->latest('id')->limit(5)->get()
                ->filter(fn ($c) => $user->can('decide', $c))->each(fn (LocationCorrection $c) => $items->push([
                    'type' => 'Koreksi koordinat', 'tone' => 'sky', 'at' => $c->created_at, 'title' => $c->customer->name,
                    'detail' => 'Diajukan '.$c->requester->name.'. Titik baru '.round($c->lat, 4).', '.round($c->lng, 4).'.',
                    'review' => route('corrections.index'), 'approve' => route('corrections.update', $c), 'method' => 'PATCH',
                ]));
        }

        if ($user->can('campaigns.approve')) {
            Campaign::query()->where('status', 'pending_approval')->with('owner:id,name')->latest('updated_at')->limit(5)->get()
                ->filter(fn ($c) => $user->can('approve', $c))->each(fn (Campaign $c) => $items->push([
                    'type' => 'Campaign', 'tone' => 'violet', 'at' => $c->updated_at, 'title' => $c->name,
                    'detail' => $c->owner->name.' · kirim '.$c->scheduled_at?->translatedFormat('j M H.i'),
                    'review' => route('campaigns.show', $c), 'approve' => route('campaigns.approval', $c), 'method' => 'PATCH',
                ]));
        }

        return $items->sortByDesc('at')->take(6)->values();
    }

    /**
     * Kunjungan yang ditandai sistem dan menunggu review.
     *
     * @return Collection<int, Visit>
     */
    public function integrity(User $user, int $limit = 4): Collection
    {
        if ($this->access->levelFor($user) === AccessLevel::Own) {
            return collect();
        }

        return Visit::query()->where('review', 'pending')->with(['customer:id,name,deleted_at', 'user:id,name', 'flags'])->latest('id')->limit($limit)->get();
    }

    /**
     * Perbandingan perusahaan yang diakses pengguna (hanya bila lebih dari satu).
     *
     * @return list<array<string, mixed>>
     */
    public function companyComparison(User $user, Period $period): array
    {
        $companies = $user->companies()->get();

        if ($companies->count() < 2) {
            return [];
        }

        $previous = $this->context->id();
        $rows = [];

        foreach ($companies as $company) {
            $this->context->set($company);
            $user->unsetRelation('roles')->unsetRelation('permissions');

            $k = $this->kpis($user, $period);
            $rows[] = ['company' => $company, 'leads' => $k['total_leads'], 'active' => $k['active'], 'quotations' => $k['quotations_sent'], 'won' => $k['won'], 'rate' => $k['closing_rate'], 'pipeline' => $k['pipeline_value']];
        }

        $this->context->set($previous);
        $user->unsetRelation('roles')->unsetRelation('permissions');

        return $rows;
    }

    /**
     * Beranda mobile: capaian minggu ini terhadap target (target bulanan dibagi rata ke minggu).
     *
     * @return list<array{label: string, done: int, goal: int}>
     */
    public function weekly(User $user): array
    {
        $week = Period::range(CarbonImmutable::now()->startOfWeek()->format('Y-m-d'), CarbonImmutable::now()->endOfWeek()->format('Y-m-d'));
        $actual = $this->metrics->actualsByUser($user, $week)[$user->getKey()] ?? [];
        $targets = $this->metrics->targetsByUser(CarbonImmutable::now()->startOfMonth())[$user->getKey()] ?? [];
        $perWeek = fn (TargetMetric $m) => (int) ceil(($targets[$m->value] ?? 0) / 4.33);

        $blastToday = CampaignRecipient::query()
            ->whereHas('campaign', fn ($q) => $q->where('owner_id', $user->getKey()))->where('sent_at', '>=', CarbonImmutable::now()->startOfDay())->count();

        return [
            ['label' => 'Kunjungan', 'done' => $actual['visits'] ?? 0, 'goal' => $perWeek(TargetMetric::Visits)],
            ['label' => 'Quotation terkirim', 'done' => $actual['quotations'] ?? 0, 'goal' => $perWeek(TargetMetric::Quotations)],
            ['label' => 'Blast hari ini', 'done' => $blastToday, 'goal' => (int) config('crm.campaign.daily_cap.whatsapp')],
        ];
    }

    /**
     * Agenda hari ini: kunjungan dan task jatuh tempo milik pengguna, urut jam.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function agenda(User $user): Collection
    {
        $from = CarbonImmutable::now()->startOfDay();
        $to = CarbonImmutable::now()->endOfDay();
        $items = collect();

        if ($user->can('visits.view')) {
            Visit::query()->where('user_id', $user->getKey())->whereBetween('scheduled_at', [$from, $to])->where('status', '!=', 'cancelled')->with('customer:id,name,deleted_at')->get()
                ->each(fn (Visit $v) => $items->push([
                    'time' => $v->scheduled_at, 'type' => 'Kunjungan · '.mb_strtolower($v->status->value === 'planned' ? ($v->approval->value === 'approved' ? 'disetujui' : $v->approval->label()) : $v->status->label()),
                    'tone' => $v->status->value === 'done' ? 'done' : 'plan', 'title' => $v->customer->name, 'detail' => $v->purpose, 'url' => route('visits.show', $v),
                ]));
        }

        if ($user->can('tasks.view')) {
            Task::query()->open()->where('assignee_id', $user->getKey())->where('due_at', '<=', $to)->with('customer:id,name,deleted_at')->orderBy('due_at')->limit(8)->get()
                ->each(fn (Task $t) => $items->push([
                    'time' => $t->due_at, 'type' => 'Follow-up'.($t->isLate() ? ' · terlambat '.(int) $t->due_at->startOfDay()->diffInDays($from).' hari' : ''),
                    'tone' => $t->isLate() ? 'late' : 'task', 'title' => $t->customer?->name ?? $t->title, 'detail' => $t->title, 'url' => route('tasks.index'),
                ]));
        }

        return $items->sortBy('time')->values();
    }

    /**
     * Balasan WhatsApp terbaru yang belum ditangani.
     *
     * @return Collection<int, WaMessage>
     */
    public function replies(User $user, int $limit = 2): Collection
    {
        if (! $user->can('wa_inbox.view')) {
            return collect();
        }

        $query = WaMessage::query()->whereNull('handled_at');

        if ($this->access->levelFor($user) === AccessLevel::Own) {
            $query->whereHas('waNumber', fn ($n) => $n->where('user_id', $user->getKey()));
        }

        return $query->with(['customer:id,name,deleted_at', 'contact:id,name'])->latest('received_at')->limit($limit)->get();
    }
}
