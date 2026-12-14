<?php

namespace App\Modules\Messenger\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Models\Customer;
use App\Modules\Messenger\Actions\AssignMessengerTask;
use App\Modules\Messenger\Actions\CancelMessengerTask;
use App\Modules\Messenger\Actions\CreateMessengerTask;
use App\Modules\Messenger\Http\Requests\MessengerTaskRequest;
use App\Modules\Messenger\Models\MessengerTask;
use App\Modules\Messenger\Support\MessengerRuleException;
use App\Modules\Messenger\Support\MessengerScope;
use App\Modules\Organization\Models\Branch;
use App\Support\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Layar kantor: permintaan, penugasan, dan pemantauan tugas pengantaran. */
class MessengerController extends Controller
{
    private const TABS = ['requested' => 'Menunggu penugasan', 'active' => 'Berjalan', 'done' => 'Selesai', 'all' => 'Semua'];

    public function index(Request $request, MessengerScope $scope): View
    {
        Gate::authorize('viewAny', MessengerTask::class);

        $valid = $request->validate(['tab' => ['nullable', 'in:requested,active,done,all'], 'assignee' => ['nullable', 'integer'], 'kind' => ['nullable', 'in:document,bank,other']]);
        $tab = $valid['tab'] ?? 'active';
        $base = fn () => $scope->visible($request->user())
            ->when($valid['assignee'] ?? null, fn ($q, $a) => $q->where('assignee_id', $a))
            ->when($valid['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k));

        $filters = [
            'requested' => fn ($q) => $q->where('status', 'requested'),
            'active' => fn ($q) => $q->whereIn('status', ['assigned', 'in_progress']),
            'done' => fn ($q) => $q->whereIn('status', ['completed', 'cancelled', 'postponed']),
            'all' => fn ($q) => $q,
        ];

        $counts = [];
        foreach ($filters as $key => $f) {
            $counts[$key] = $f($base())->count();
        }

        return view('messenger.index', [
            'tasks' => $filters[$tab]($base())->with(['assignee:id,name', 'requester:id,name', 'stops'])->orderByRaw("case when status = 'requested' then 0 else 1 end")->orderByRaw('due_at is null')->orderBy('due_at')->latest('id')->paginate(25)->withQueryString(),
            'tab' => $tab, 'tabs' => self::TABS, 'counts' => $counts, 'filters' => ['assignee' => $valid['assignee'] ?? null, 'kind' => $valid['kind'] ?? null],
            'messengers' => app(AssignMessengerTask::class)->candidates(),
            'kinds' => MessengerTask::KINDS,
            'canCreate' => $request->user()->can('messenger.create'),
            'canReport' => Gate::allows('report', MessengerTask::class),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', MessengerTask::class);

        $copy = $request->integer('copy') ? MessengerTask::query()->with('stops')->find($request->integer('copy')) : null;

        if ($copy && ! Gate::allows('view', $copy)) {
            $copy = null;
        }

        return view('messenger.form', [
            'copy' => $copy,
            'kinds' => MessengerTask::KINDS,
            'canAssign' => Gate::allows('assign', MessengerTask::class),
            'messengers' => app(AssignMessengerTask::class)->candidates(),
            'branches' => Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'customers' => Customer::query()->visibleTo($request->user())->orderBy('name')->limit(500)->get(['id', 'name', 'address']),
            'userBranch' => $request->user()->membershipFor(app(CompanyContext::class)->id())?->branch_id,
        ]);
    }

    public function store(MessengerTaskRequest $request, CreateMessengerTask $create): RedirectResponse
    {
        Gate::authorize('create', MessengerTask::class);

        try {
            $task = $create->handle($request->user(), $request->validated());
        } catch (MessengerRuleException $e) {
            return back()->withInput()->withErrors([$e->field ?? 'title' => $e->getMessage()]);
        }

        return redirect()->route('messenger.show', $task)->with('status', $task->status === 'assigned' ? 'Tugas dibuat dan dikirim ke '.$task->assignee()->first()->name.'.' : 'Permintaan dibuat. Koordinator akan menugaskan messenger.');
    }

    public function show(Request $request, MessengerTask $task): View
    {
        Gate::authorize('view', $task);

        $task->load(['stops.customer:id,name,deleted_at', 'requester:id,name', 'assignee:id,name', 'branch', 'events.user:id,name', 'parent:id,number']);

        return view('messenger.show', [
            'task' => $task,
            'canAssign' => Gate::allows('assign', $task) && in_array($task->status, ['requested', 'assigned'], true) && $task->started_at === null,
            'canCancel' => Gate::allows('cancel', $task),
            'messengers' => app(AssignMessengerTask::class)->candidates($task->branch_id),
            'children' => MessengerTask::query()->where('parent_id', $task->getKey())->get(['id', 'number', 'status', 'due_at']),
        ]);
    }

    public function assign(Request $request, MessengerTask $task, AssignMessengerTask $assign): RedirectResponse
    {
        Gate::authorize('assign', $task);

        $data = $request->validate(['assignee_id' => ['required', 'integer']], ['assignee_id.required' => 'Pilih messenger.']);

        try {
            $assign->handle($task, $request->user(), (int) $data['assignee_id']);
        } catch (MessengerRuleException $e) {
            return back()->withErrors([$e->field ?? 'assignee_id' => $e->getMessage()]);
        }

        return back()->with('status', 'Tugas ditugaskan ke '.$task->assignee()->first()->name.'.');
    }

    public function cancel(Request $request, MessengerTask $task, CancelMessengerTask $cancel): RedirectResponse
    {
        Gate::authorize('cancel', $task);

        $data = $request->validate(['reason' => ['required', 'string', 'max:250']], ['reason.required' => 'Tulis alasan pembatalan.']);

        try {
            $cancel->handle($task, $request->user(), $data['reason']);
        } catch (MessengerRuleException $e) {
            return back()->withErrors([$e->field ?? 'reason' => $e->getMessage()]);
        }

        return back()->with('status', 'Tugas dibatalkan.');
    }
}
