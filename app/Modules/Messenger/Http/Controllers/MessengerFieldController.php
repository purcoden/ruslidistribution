<?php

namespace App\Modules\Messenger\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Messenger\Actions\RecordCheckpoint;
use App\Modules\Messenger\Models\MessengerTask;
use App\Modules\Messenger\Support\MessengerRuleException;
use App\Modules\Messenger\Support\MessengerScope;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Layar HP messenger. Tugas bisa datang dari beberapa perusahaan sekaligus, jadi daftar dibaca lintas perusahaan
 * milik pengguna ini saja, dan konteks perusahaan dipasang per tugas saat membuka atau mengirim checkpoint.
 */
class MessengerFieldController extends Controller
{
    public function my(Request $request, CompanyContext $context): View
    {
        abort_unless($request->user()->can('messenger.view') || $request->user()->companies()->exists(), 403);

        $user = $request->user();
        $companyIds = $user->companies()->pluck('companies.id');

        $tasks = $context->unscoped(fn () => MessengerTask::query()
            ->where('assignee_id', $user->getKey())->whereIn('company_id', $companyIds)
            ->where(fn ($q) => $q->whereIn('status', ['assigned', 'in_progress'])->orWhere(fn ($w) => $w->where('status', 'completed')->where('completed_at', '>=', now()->startOfDay())))
            ->with(['stops', 'company:id,code,name'])->orderByRaw('due_at is null')->orderBy('due_at')->orderBy('id')->get());

        return view('messenger.my', ['tasks' => $tasks]);
    }

    public function work(Request $request, MessengerScope $scope, int $id): View
    {
        $task = $scope->enterOwnTask($request->user(), $id);
        Gate::authorize('perform', $task);

        return view('messenger.work', ['task' => $task, 'proof' => $task->proofRules()]);
    }

    public function checkpoint(Request $request, MessengerScope $scope, RecordCheckpoint $record, int $id): JsonResponse
    {
        $task = $scope->enterOwnTask($request->user(), $id);
        Gate::authorize('perform', $task);

        $data = $request->validate([
            'type' => ['required', 'in:'.implode(',', RecordCheckpoint::TYPES)],
            'uuid' => ['required', 'regex:/^[A-Za-z0-9-]{16,40}$/'],
            'stop_id' => ['nullable', 'integer'],
            'occurred_at' => ['nullable', 'date'],
            'lat' => ['nullable', 'numeric'], 'lng' => ['nullable', 'numeric'], 'accuracy_m' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'receiver_name' => ['nullable', 'string', 'max:120'], 'reason' => ['nullable', 'string', 'max:255'], 'note' => ['nullable', 'string', 'max:500'],
            'reschedule_at' => ['nullable', 'date', 'after:now'],
            'signature' => ['nullable', 'string', 'max:600000'],
            'photo' => ['nullable', 'image', 'max:8192'],
        ]);

        try {
            $result = $record->handle($task, $request->user(), $data, $request->file('photo'));
        } catch (MessengerRuleException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => [$e->field ?? 'checkpoint' => [$e->getMessage()]]], 422);
        }

        $fresh = $result['task'];

        return response()->json([
            'ok' => true, 'duplicate' => $result['duplicate'], 'status' => $fresh->status, 'ready_to_return' => $fresh->readyToReturn(),
            'stops' => $fresh->stops->map(fn ($s) => ['id' => $s->id, 'status' => $s->status])->all(),
            'message' => ['arrive' => 'Tiba tercatat.', 'finish' => 'Tujuan selesai.', 'fail' => 'Kegagalan tercatat.', 'return' => 'Selamat datang kembali. Tugas selesai.'][$data['type']],
        ]);
    }
}
