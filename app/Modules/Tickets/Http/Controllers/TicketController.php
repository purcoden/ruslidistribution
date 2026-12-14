<?php

namespace App\Modules\Tickets\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Tickets\Actions\AssignTicket;
use App\Modules\Tickets\Actions\BlockTicket;
use App\Modules\Tickets\Actions\CancelTicket;
use App\Modules\Tickets\Actions\CommentTicket;
use App\Modules\Tickets\Actions\CreateTicket;
use App\Modules\Tickets\Actions\ReopenTicket;
use App\Modules\Tickets\Actions\ResolveTicket;
use App\Modules\Tickets\Actions\StartTicket;
use App\Modules\Tickets\Http\Requests\TicketRequest;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Support\ItTeam;
use App\Modules\Tickets\Support\TicketRuleException;
use App\Modules\Tickets\Support\TicketScope;
use App\Support\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Tiket kendala IT: karyawan mengajukan, staf IT mengerjakan, leader IT menugaskan. */
class TicketController extends Controller
{
    private const TABS = ['new' => 'Baru', 'active' => 'Dikerjakan', 'blocked' => 'Terkendala', 'done' => 'Selesai', 'all' => 'Semua'];

    public function __construct(private readonly ItTeam $it, private readonly CompanyContext $context) {}

    public function index(Request $request, TicketScope $scope): View
    {
        Gate::authorize('viewAny', Ticket::class);

        $valid = $request->validate([
            'tab' => ['nullable', 'in:new,active,blocked,done,all'], 'assignee' => ['nullable', 'integer'], 'company' => ['nullable', 'integer'],
            'category' => ['nullable', 'in:'.implode(',', array_keys(Ticket::CATEGORIES))], 'q' => ['nullable', 'string', 'max:80'],
        ]);
        $tab = $valid['tab'] ?? 'new';
        $across = $scope->visibleAcross($request->user());
        $base = fn () => $across->clone()
            ->when($valid['company'] ?? null, fn ($q, $c) => $q->where('company_id', $c))
            ->when($valid['assignee'] ?? null, fn ($q, $a) => $q->where('assignee_id', $a))
            ->when($valid['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->when($valid['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w->where('title', 'like', '%'.addcslashes($term, '%_\\').'%')->orWhere('number', 'like', '%'.addcslashes($term, '%_\\').'%')));

        $filters = [
            'new' => fn ($q) => $q->where('status', 'open'),
            'active' => fn ($q) => $q->where('status', 'in_progress'),
            'blocked' => fn ($q) => $q->where('status', 'blocked'),
            'done' => fn ($q) => $q->whereIn('status', ['resolved', 'cancelled']),
            'all' => fn ($q) => $q,
        ];

        $counts = [];
        foreach ($filters as $key => $f) {
            $counts[$key] = $f($base())->count();
        }

        $user = $request->user();

        return view('tickets.index', [
            'tickets' => $filters[$tab]($base())->with(['assignee:id,name', 'requester:id,name', 'branch', 'visitBranch', 'company:id,code,name'])
                ->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")->latest('id')->paginate(25)->withQueryString(),
            'tab' => $tab, 'tabs' => self::TABS, 'counts' => $counts,
            'companies' => $this->companiesFor($user),
            'assignees' => User::query()->whereIn('id', $base()->whereNotNull('assignee_id')->distinct()->pluck('assignee_id'))->orderBy('name')->get(['id', 'name']),
            'filters' => ['company' => $valid['company'] ?? null, 'assignee' => $valid['assignee'] ?? null, 'category' => $valid['category'] ?? null, 'q' => $valid['q'] ?? null],
            'isStaff' => $scope->isStaff($user), 'isIt' => $this->it->isMember($user),
            'staff' => app(AssignTicket::class)->candidates(),
            'categories' => Ticket::CATEGORIES,
            'canReport' => Gate::allows('report', Ticket::class),
            'canCreate' => Gate::allows('create', Ticket::class),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Ticket::class);

        $user = $request->user();
        $companies = $this->companiesFor($user);

        return view('tickets.form', [
            'categories' => Ticket::CATEGORIES, 'priorities' => Ticket::PRIORITIES, 'phone' => $user->phone,
            'canDispatch' => Gate::allows('dispatch', Ticket::class), 'canAssign' => Gate::allows('assign', Ticket::class),
            'staff' => app(AssignTicket::class)->candidates(),
            'branches' => $this->branchOptions($user, $companies),
        ]);
    }

    public function store(TicketRequest $request, CreateTicket $create): RedirectResponse
    {
        Gate::authorize('create', Ticket::class);

        // Pemohon tidak memilih perusahaan: tiket masuk ke perusahaannya sendiri, atau ke perusahaan
        // pemilik cabang yang dikunjungi bila ini penugasan kunjungan tim IT.
        $company = $this->targetCompany($request);

        try {
            $ticket = $this->context->using($company, function () use ($request, $create) {
                $request->user()->unsetRelation('roles')->unsetRelation('permissions');

                return $create->handle($request->user(), $request->validated());
            });
        } catch (TicketRuleException $e) {
            return back()->withInput()->withErrors([$e->field ?? 'title' => $e->getMessage()]);
        }

        return redirect()->route('tickets.show', $ticket)->with('status', $ticket->onsite ? 'Penugasan kunjungan cabang dibuat.' : 'Tiket dikirim ke tim IT. Anda akan diberi tahu saat dikerjakan.');
    }

    public function show(Request $request, Ticket $ticket): View
    {
        Gate::authorize('view', $ticket);

        $ticket->load(['requester:id,name,phone', 'assignee:id,name', 'branch', 'visitBranch', 'events.user:id,name', 'events.attachments', 'attachments']);
        $user = $request->user();

        return view('tickets.show', [
            'ticket' => $ticket,
            'canAssign' => Gate::allows('assign', $ticket) && $ticket->isOpen(),
            'canComment' => Gate::allows('comment', $ticket), 'canReopen' => Gate::allows('reopen', $ticket),
            'canWork' => Gate::allows('work', $ticket), 'isIt' => $this->it->isMember($user),
            'canCancel' => Gate::allows('cancel', $ticket),
            'staff' => app(AssignTicket::class)->candidates(),
            'isStaff' => app(TicketScope::class)->isStaff($user),
            'now' => now(),
        ]);
    }

    public function comment(Request $request, Ticket $ticket, CommentTicket $comment): RedirectResponse
    {
        Gate::authorize('comment', $ticket);
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:2000'],
            'attachments' => ['nullable', 'array', 'max:'.config('tickets.attachments.max')],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,pdf', 'max:'.config('tickets.attachments.max_kb')],
        ], ['body.max' => 'Komentar maksimal 2.000 karakter.', 'attachments.max' => 'Maksimal '.config('tickets.attachments.max').' lampiran.', 'attachments.*.mimes' => 'Lampiran harus JPG, PNG, atau PDF.', 'attachments.*.max' => 'Lampiran maksimal '.((int) config('tickets.attachments.max_kb') / 1024).' MB.']);

        try {
            $comment->handle($ticket, $request->user(), (string) ($data['body'] ?? ''), $request->file('attachments', []));
        } catch (TicketRuleException $e) {
            return back()->withErrors([$e->field ?? 'body' => $e->getMessage()]);
        }

        return back()->with('status', 'Komentar terkirim.');
    }

    public function reopen(Request $request, Ticket $ticket, ReopenTicket $reopen): RedirectResponse
    {
        Gate::authorize('reopen', $ticket);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']], ['reason.required' => 'Tulis alasan membuka kembali.', 'reason.max' => 'Alasan maksimal 1.000 karakter.']);

        return $this->run($ticket, fn () => $reopen->handle($ticket, $request->user(), $data['reason']), 'Tiket dibuka kembali dan masuk antrean tim IT.', 'reason');
    }

    public function assign(Request $request, Ticket $ticket, AssignTicket $assign): RedirectResponse
    {
        Gate::authorize('assign', $ticket);
        $data = $request->validate(['assignee_id' => ['required', 'integer']], ['assignee_id.required' => 'Pilih staf IT.']);

        return $this->run($ticket, fn () => $assign->handle($ticket, $request->user(), (int) $data['assignee_id']), fn () => 'Tiket ditugaskan ke '.$ticket->assignee()->first()?->name.'.', 'assignee_id');
    }

    public function start(Request $request, Ticket $ticket, StartTicket $start): RedirectResponse
    {
        Gate::authorize('work', $ticket);

        return $this->run($ticket, fn () => $start->handle($ticket, $request->user()), $ticket->status === 'blocked' ? 'Pengerjaan dilanjutkan. Durasi kerja dihitung lagi.' : 'Pengerjaan dimulai. Durasi mulai dihitung.');
    }

    public function block(Request $request, Ticket $ticket, BlockTicket $block): RedirectResponse
    {
        Gate::authorize('work', $ticket);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']], ['reason.required' => 'Tulis alasan kendala.', 'reason.max' => 'Alasan maksimal 1.000 karakter.']);

        return $this->run($ticket, fn () => $block->handle($ticket, $request->user(), $data['reason']), 'Kendala dicatat. Durasi kerja dijeda.', 'reason');
    }

    public function resolve(Request $request, Ticket $ticket, ResolveTicket $resolve): RedirectResponse
    {
        Gate::authorize('work', $ticket);
        $data = $request->validate(['resolution' => ['required', 'string', 'max:2000']], ['resolution.required' => 'Tulis tindakan atau solusi yang dilakukan.', 'resolution.max' => 'Maksimal 2.000 karakter.']);

        return $this->run($ticket, fn () => $resolve->handle($ticket, $request->user(), $data['resolution']), 'Tiket selesai. Pemohon diberi tahu.', 'resolution');
    }

    public function cancel(Request $request, Ticket $ticket, CancelTicket $cancel): RedirectResponse
    {
        Gate::authorize('cancel', $ticket);
        $data = $request->validate(['reason' => ['required', 'string', 'max:250']], ['reason.required' => 'Tulis alasan pembatalan.', 'reason.max' => 'Alasan maksimal 250 karakter.']);

        return $this->run($ticket, fn () => $cancel->handle($ticket, $request->user(), $data['reason']), 'Tiket dibatalkan.', 'reason');
    }

    /**
     * Perusahaan yang boleh dipilih pengguna ini: seluruh grup untuk tim IT, selain itu perusahaan tempat ia terdaftar.
     *
     * @return Collection<int, Company>
     */
    private function companiesFor(User $user)
    {
        return Company::query()->where('active', true)->whereIn('id', $this->it->scopeCompanyIds($user))->orderBy('code')->get(['id', 'code', 'name']);
    }

    /** Perusahaan tiket: mengikuti cabang kunjungan bila ada, selain itu perusahaan pengguna sendiri. */
    private function targetCompany(Request $request): Company
    {
        $active = $this->context->current();
        $branchId = $request->integer('visit_branch_id');

        if (! $request->boolean('onsite') || $branchId === 0) {
            return $active;
        }

        $branch = $this->context->unscoped(fn () => Branch::query()->whereKey($branchId)->first(['id', 'company_id']));

        if ($branch === null || (int) $branch->company_id === (int) $active->getKey()) {
            return $active;
        }

        $company = $this->companiesFor($request->user())->firstWhere('id', (int) $branch->company_id);
        abort_if($company === null, 403);

        return $company;
    }

    /**
     * Cabang yang bisa dikunjungi: seluruh cabang grup untuk tim IT, diberi kode perusahaan supaya jelas.
     *
     * @return array<int, string>
     */
    private function branchOptions(User $user, $companies): array
    {
        $many = $companies->count() > 1;

        return $this->context->unscoped(fn () => Branch::query()->where('active', true)->whereIn('company_id', $companies->pluck('id'))->orderBy('name')->get(['id', 'company_id', 'name']))
            ->sortBy(fn ($b) => $b->name)
            ->mapWithKeys(fn ($b) => [$b->id => $b->name.($many ? ' ('.$companies->firstWhere('id', (int) $b->company_id)?->code.')' : '')])
            ->all();
    }

    private function run(Ticket $ticket, \Closure $action, string|\Closure $message, string $field = 'ticket'): RedirectResponse
    {
        try {
            $action();
        } catch (TicketRuleException $e) {
            return back()->withErrors([$e->field ?? $field => $e->getMessage()]);
        }

        return redirect()->route('tickets.show', $ticket)->with('status', $message instanceof \Closure ? $message() : $message);
    }
}
