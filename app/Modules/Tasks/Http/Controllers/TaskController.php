<?php

namespace App\Modules\Tasks\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Pipeline\Support\LeadAssigner;
use App\Modules\Tasks\Http\Requests\TaskRequest;
use App\Modules\Tasks\Models\Interaction;
use App\Modules\Tasks\Models\Task;
use App\Support\Enums\InteractionKind;
use App\Support\Enums\TaskPriority;
use App\Support\Enums\TaskType;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TaskController extends Controller
{
    private const TABS = ['today' => 'Hari ini', 'late' => 'Terlambat', 'soon' => 'Mendatang', 'done' => 'Selesai'];

    public function index(Request $request, Access $access): View
    {
        Gate::authorize('viewAny', Task::class);

        $validated = $request->validate([
            'tab' => ['nullable', 'in:today,late,soon,done'],
            'scope' => ['nullable', 'in:mine,all'],
            'sales' => ['nullable', 'integer'],
            'type' => ['nullable', 'in:'.implode(',', array_map(fn ($t) => $t->value, TaskType::cases()))],
            't' => ['nullable', 'integer'],
        ]);

        $user = $request->user();
        $tab = $validated['tab'] ?? 'today';
        $canSeeAll = $access->levelFor($user) !== AccessLevel::Own;
        $scope = $canSeeAll ? ($validated['scope'] ?? 'mine') : 'mine';

        $salesFilter = $canSeeAll && $scope === 'all' ? ($validated['sales'] ?? null) : null;
        $typeFilter = $validated['type'] ?? null;

        $base = fn () => Task::query()
            ->when($scope === 'mine', fn ($q) => $q->where('assignee_id', $user->getKey()))
            ->when($salesFilter, fn ($q, $id) => $q->where('assignee_id', $id))
            ->when($typeFilter, fn ($q, $t) => $q->where('type', $t));

        $startOfToday = CarbonImmutable::now()->startOfDay();
        $endOfToday = $startOfToday->endOfDay();

        $counts = [
            'today' => $base()->open()->whereBetween('due_at', [$startOfToday, $endOfToday])->count(),
            'late' => $base()->open()->where('due_at', '<', $startOfToday)->count(),
            'soon' => $base()->open()->where('due_at', '>', $endOfToday)->count(),
            'done' => $base()->whereNotNull('done_at')->where('done_at', '>=', now()->subDays(30))->count(),
        ];

        $tasks = $base()
            ->with(['customer:id,name,deleted_at', 'customer.primaryContact', 'opportunity:id,title', 'assignee:id,name'])
            ->when($tab === 'today', fn ($q) => $q->open()->whereBetween('due_at', [$startOfToday, $endOfToday])->orderBy('due_at'))
            ->when($tab === 'late', fn ($q) => $q->open()->where('due_at', '<', $startOfToday)->orderBy('due_at'))
            ->when($tab === 'soon', fn ($q) => $q->open()->where('due_at', '>', $endOfToday)->orderBy('due_at'))
            ->when($tab === 'done', fn ($q) => $q->whereNotNull('done_at')->where('done_at', '>=', now()->subDays(30))->orderByDesc('done_at'))
            ->limit(200)
            ->get();

        $selected = null;
        if (isset($validated['t'])) {
            $selected = $base()->with(['customer:id,name,deleted_at', 'opportunity:id,title', 'assignee:id,name'])->find($validated['t']);
        }

        $history = $selected?->customer_id
            ? Interaction::query()->where('customer_id', $selected->customer_id)->with('user:id,name')->latest('occurred_at')->limit(8)->get()
            : collect();

        $counts30 = Task::query()->where('origin', 'like', 'rule:%')->where('created_at', '>=', now()->subDays(30))
            ->when($scope === 'mine', fn ($q) => $q->where('assignee_id', $user->getKey()))
            ->selectRaw('origin, count(*) as n')->groupBy('origin')->pluck('n', 'origin');
        $automations = collect([
            'rule:lead_assigned' => ['Lead baru ditugaskan', 'Telepon pertama dibuat untuk sales penerima, jatuh tempo '.(int) config('crm.pipeline.lead_sla_hours', 4).' jam setelah penugasan.'],
            'rule:visit_done' => ['Kunjungan selesai', 'Follow-up dibuat otomatis dari laporan kunjungan (tanggal dari laporan, atau standar).'],
            'rule:visit_quotation' => ['Laporan minta quotation', 'Task menyiapkan quotation bila laporan kunjungan menandai butuh quotation.'],
            'rule:quotation_sent' => ['Quotation terkirim', 'Task menanyakan tanggapan customer beberapa hari setelah quotation dikirim.'],
            'rule:retention' => ['Customer lama tidak aktif', 'Dibuat pemindai harian untuk customer yang lama tanpa transaksi atau interaksi.'],
        ])->map(fn ($r, $origin) => ['title' => $r[0], 'detail' => $r[1], 'count' => (int) ($counts30[$origin] ?? 0)])->values()->all();

        return view('tasks.index', [
            'automations' => $automations,
            'selected' => $selected,
            'history' => $history,
            'kinds' => InteractionKind::cases(),
            'filters' => ['sales' => $salesFilter, 'type' => $typeFilter],
            'tasks' => $tasks,
            'tab' => $tab,
            'tabs' => self::TABS,
            'counts' => $counts,
            'scope' => $scope,
            'canSeeAll' => $canSeeAll,
            'types' => TaskType::cases(),
            'priorities' => TaskPriority::cases(),
            'assignees' => $canSeeAll ? app(LeadAssigner::class)->candidates() : collect(),
            'canCreate' => $user->can('tasks.create'),
        ]);
    }

    public function store(TaskRequest $request, Access $access): RedirectResponse
    {
        Gate::authorize('create', Task::class);

        $user = $request->user();
        $validated = $request->validated();

        $customerId = $validated['customer_id'] ?? null;
        $opportunityId = $validated['opportunity_id'] ?? null;

        if ($customerId !== null) {
            abort_unless(Customer::query()->visibleTo($user)->whereKey($customerId)->exists(), 403);
        }

        if ($opportunityId !== null) {
            $opportunity = Opportunity::query()->visibleTo($user)->find($opportunityId);
            abort_if($opportunity === null, 403);
            $customerId ??= $opportunity->customer_id;
        }

        $assigneeId = $access->levelFor($user) === AccessLevel::Own
            ? $user->getKey()
            : ($validated['assignee_id'] ?? $user->getKey());

        $task = new Task([
            'customer_id' => $customerId,
            'opportunity_id' => $opportunityId,
            'assignee_id' => $assigneeId,
            'type' => $validated['type'],
            'title' => $validated['title'],
            'due_at' => CarbonImmutable::parse($validated['due_date'].' '.($validated['due_time'] ?? '09:00')),
            'priority' => $validated['priority'] ?? TaskPriority::Medium->value,
            'origin' => 'manual',
        ]);
        $task->save();

        if ((int) $assigneeId !== (int) $user->getKey()) {
            app(Notifier::class)->send(
                User::query()->find($assigneeId), 'task_assigned', 'Task baru untuk Anda', $task->title, '/tasks', $user->getKey(),
            );
        }

        return back()->with('status', 'Task dibuat.');
    }

    public function toggle(Task $task): RedirectResponse
    {
        Gate::authorize('update', $task);

        $task->forceFill(['done_at' => $task->isDone() ? null : now()])->save();

        return back()->with('status', $task->isDone() ? 'Task selesai.' : 'Task dibuka kembali.');
    }
}
