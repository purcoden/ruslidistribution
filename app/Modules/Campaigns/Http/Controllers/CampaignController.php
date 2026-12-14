<?php

namespace App\Modules\Campaigns\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Campaigns\Actions\SaveCampaign;
use App\Modules\Campaigns\Http\Requests\CampaignRequest;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignClick;
use App\Modules\Campaigns\Models\CampaignRecipient;
use App\Modules\Campaigns\Models\CampaignTemplate;
use App\Modules\Campaigns\Models\WaNumber;
use App\Modules\Campaigns\Support\AudienceBuilder;
use App\Modules\Campaigns\Support\CampaignDispatcher;
use App\Modules\Campaigns\Support\CampaignRuleException;
use App\Modules\Campaigns\Support\DomainHealth;
use App\Modules\Campaigns\Support\EmailBlocks;
use App\Modules\Campaigns\Support\EmailChecks;
use App\Modules\Campaigns\Support\Personalizer;
use App\Modules\Customers\Models\Customer;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Support\Enums\CampaignChannel;
use App\Support\Enums\CampaignStatus;
use App\Support\Enums\RecipientStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CampaignController extends Controller
{
    private const GROUPS = [
        'draft' => [CampaignStatus::Draft],
        'scheduled' => [CampaignStatus::PendingApproval, CampaignStatus::Scheduled],
        'running' => [CampaignStatus::Sending, CampaignStatus::Paused],
        'done' => [CampaignStatus::Completed, CampaignStatus::Cancelled],
    ];

    private const LABELS = ['draft' => 'Draft', 'scheduled' => 'Terjadwal', 'running' => 'Berjalan', 'done' => 'Selesai'];

    public function index(Request $request, Access $access): View
    {
        Gate::authorize('viewAny', Campaign::class);

        $tab = $request->validate(['tab' => ['nullable', 'in:draft,scheduled,running,done']])['tab'] ?? 'draft';
        $user = $request->user();

        $base = fn (string $key) => $access->scopeVisible(Campaign::query(), $user)
            ->whereIn('status', array_map(fn ($s) => $s->value, self::GROUPS[$key]));

        $counts = [];
        foreach (array_keys(self::GROUPS) as $key) {
            $counts[$key] = $base($key)->count();
        }

        return view('campaigns.index', [
            'campaigns' => $base($tab)->with('owner:id,name')->withCount('recipients')->latest('id')->limit(100)->get(),
            'tabs' => self::LABELS,
            'tab' => $tab,
            'counts' => $counts,
            'canCreate' => $user->can('campaigns.create'),
        ]);
    }

    public function create(Request $request, Access $access): View
    {
        Gate::authorize('create', Campaign::class);

        return view('campaigns.form', $this->formData($request, $access, new Campaign(['channel' => $request->input('channel') === 'whatsapp' ? 'whatsapp' : 'email'])));
    }

    public function store(CampaignRequest $request, SaveCampaign $save): RedirectResponse
    {
        Gate::authorize('create', Campaign::class);

        try {
            $campaign = $save->handle($request->user(), $request->validated());
        } catch (CampaignRuleException $e) {
            return back()->withInput()->withErrors([$e->field ?? 'name' => $e->getMessage()]);
        }

        return redirect()->route('campaigns.show', $campaign)->with('status', 'Draft disimpan. Periksa audiens lalu jadwalkan.');
    }

    public function show(Request $request, Campaign $campaign, AudienceBuilder $audience, CampaignDispatcher $dispatcher): View
    {
        Gate::authorize('view', $campaign);

        $campaign->load(['owner:id,name,email', 'waNumber:id,label,display_phone']);

        $counts = $campaign->recipients()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $c = fn (RecipientStatus ...$s) => (int) collect($s)->sum(fn ($x) => $counts[$x->value] ?? 0);

        $filter = $request->validate(['status' => ['nullable', 'in:'.implode(',', array_map(fn ($s) => $s->value, RecipientStatus::cases()))]])['status'] ?? null;

        return view('campaigns.show', [
            'campaign' => $campaign,
            'funnel' => [
                'total' => (int) $counts->sum(),
                'sent' => $c(RecipientStatus::Sent, RecipientStatus::Delivered, RecipientStatus::Read, RecipientStatus::Replied),
                'delivered' => $c(RecipientStatus::Delivered, RecipientStatus::Read, RecipientStatus::Replied),
                'read' => $c(RecipientStatus::Read, RecipientStatus::Replied),
                'replied' => $c(RecipientStatus::Replied),
                'failed' => $c(RecipientStatus::Failed),
                'skipped' => $c(RecipientStatus::Skipped),
                'waiting' => $c(RecipientStatus::Pending, RecipientStatus::Queued),
            ],
            'recipients' => $campaign->recipients()->with('customer:id,name,deleted_at')
                ->when($filter, fn ($q) => $q->where('status', $filter))->orderBy('id')->paginate(25)->withQueryString(),
            'filter' => $filter,
            'statuses' => RecipientStatus::cases(),
            'audienceCount' => $campaign->isEditable() ? count($audience->build($campaign->owner, $campaign->channel, $campaign->audience ?? [])) : null,
            'quota' => ['left' => $dispatcher->remainingQuota($campaign), 'cap' => (int) config('crm.campaign.daily_cap')[$campaign->channel->value]],
            'can' => [
                'manage' => Gate::allows('manage', $campaign),
                'approve' => Gate::allows('approve', $campaign),
            ],
            'hasPreview' => $campaign->channel === CampaignChannel::Email && $campaign->hasEmailContent(),
            'checks' => $campaign->channel === CampaignChannel::Email && $campaign->isEditable()
                ? EmailChecks::for($campaign, count($audience->build($campaign->owner, $campaign->channel, $campaign->audience ?? [])))
                : [],
            'links' => $campaign->channel === CampaignChannel::Email && $campaign->status !== CampaignStatus::Draft
                ? CampaignClick::query()->where('campaign_id', $campaign->getKey())->selectRaw('url, count(*) as n, count(distinct recipient_id) as people')->groupBy('url')->orderByDesc('n')->limit(10)->get()
                : collect(),
            'domainHealth' => $campaign->channel === CampaignChannel::Email && $campaign->isEditable() ? app(DomainHealth::class)->check() : [],
            'clicked' => (int) $campaign->recipients()->whereNotNull('clicked_at')->count(),
            'engaged' => $this->engaged($campaign),
        ]);
    }

    public function edit(Request $request, Campaign $campaign, Access $access): View|RedirectResponse
    {
        Gate::authorize('manage', $campaign);

        if (! $campaign->canEditContent()) {
            return redirect()->route('campaigns.show', $campaign)->withErrors(['status' => 'Hanya draft, atau email terjadwal sebelum 1 jam menjelang kirim, yang bisa diubah.']);
        }

        return view('campaigns.form', $this->formData($request, $access, $campaign));
    }

    public function update(CampaignRequest $request, Campaign $campaign, SaveCampaign $save): RedirectResponse
    {
        Gate::authorize('manage', $campaign);

        try {
            $save->handle($request->user(), $request->validated(), $campaign);
        } catch (CampaignRuleException $e) {
            return back()->withInput()->withErrors([$e->field ?? 'name' => $e->getMessage()]);
        }

        return redirect()->route('campaigns.show', $campaign)->with('status', 'Perubahan disimpan.');
    }

    public function destroy(Campaign $campaign): RedirectResponse
    {
        Gate::authorize('manage', $campaign);

        if (! $campaign->isEditable()) {
            return back()->withErrors(['status' => 'Hanya draft yang bisa dihapus. Campaign lain bisa dibatalkan.']);
        }

        $campaign->delete();

        return redirect()->route('campaigns.index')->with('status', 'Draft dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Request $request, Access $access, Campaign $campaign): array
    {
        $user = $request->user();
        $own = $access->levelFor($user) === AccessLevel::Own;

        return [
            'campaign' => $campaign,
            'numbers' => WaNumber::query()->where('active', true)->when($own, fn ($q) => $q->where('user_id', $user->getKey()))->orderBy('label')->get(['id', 'label', 'display_phone']),
            'branches' => Branch::query()->orderBy('name')->get(['id', 'name']),
            'industries' => Customer::query()->visibleTo($user)->whereNotNull('industry')->distinct()->orderBy('industry')->pluck('industry'),
            'tokens' => Personalizer::TOKENS,
            'templates' => CampaignTemplate::query()->orderBy('name')->get(['id', 'name', 'created_by']),
            'presets' => EmailBlocks::presets(),
            'blockTypes' => EmailBlocks::TYPES,
            'startBlocks' => $this->startBlocks($request, $campaign),
            'startPreheader' => $campaign->preheader ?? $this->startTemplate($request)['preheader'] ?? '',
            'tokenList' => array_keys(Personalizer::TOKENS),
        ];
    }

    /**
     * Template terpilih lewat ?template=preset:tarif atau ?template=ID (hanya saat membuat baru).
     *
     * @return ?array{preheader: string, blocks: list<array<string, string>>}
     */
    private function startTemplate(Request $request): ?array
    {
        $key = (string) $request->query('template', '');

        if (str_starts_with($key, 'preset:')) {
            return EmailBlocks::presets()[substr($key, 7)] ?? null;
        }

        $template = ctype_digit($key) ? CampaignTemplate::query()->find((int) $key) : null;

        return $template ? ['preheader' => (string) $template->preheader, 'blocks' => $template->blocks] : null;
    }

    /**
     * @return list<array<string, string>>
     */
    private function startBlocks(Request $request, Campaign $campaign): array
    {
        $old = $request->old('blocks');
        if (is_array($old)) {
            return array_values($old);
        }

        if (filled($campaign->blocks)) {
            return $campaign->blocks;
        }

        // Campaign lama berisi teks Markdown: jadikan satu blok teks agar bisa disunting di builder.
        if (filled($campaign->body)) {
            return [['type' => 'text', 'text' => $campaign->body]];
        }

        return $this->startTemplate($request)['blocks'] ?? [['type' => 'text', 'text' => "Yth. {{nama}},\n\n"]];
    }

    /**
     * Penerima paling terlibat: skor dari balasan, klik, dan dibuka. Hanya yang punya sinyal sama sekali.
     *
     * @return Collection<int, array{recipient: CampaignRecipient, clicks: int, score: int}>
     */
    private function engaged(Campaign $campaign): Collection
    {
        $clicks = CampaignClick::query()->where('campaign_id', $campaign->getKey())->selectRaw('recipient_id, count(*) as n')->groupBy('recipient_id')->pluck('n', 'recipient_id');

        return $campaign->recipients()->with('customer:id,name,deleted_at')
            ->where(fn ($q) => $q->whereNotNull('replied_at')->orWhereNotNull('clicked_at')->orWhereNotNull('read_at'))
            ->get()
            ->map(fn (CampaignRecipient $r) => ['recipient' => $r, 'clicks' => (int) ($clicks[$r->getKey()] ?? 0), 'score' => ($r->replied_at ? 10 : 0) + min(5, (int) ($clicks[$r->getKey()] ?? 0)) * 2 + ($r->read_at ? 1 : 0)])
            ->sortByDesc('score')->take(5)->values();
    }
}
