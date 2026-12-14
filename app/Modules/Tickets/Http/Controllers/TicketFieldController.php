<?php

namespace App\Modules\Tickets\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tickets\Actions\ArriveTicket;
use App\Modules\Tickets\Actions\BlockTicket;
use App\Modules\Tickets\Actions\ResolveTicket;
use App\Modules\Tickets\Actions\StartTicket;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Support\ItTeam;
use App\Modules\Tickets\Support\TicketRuleException;
use App\Modules\Tickets\Support\TicketScope;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Layar HP staf IT (PWA). Seperti messenger, tugas dibaca lintas perusahaan milik pengguna ini dan konteks
 * perusahaan dipasang per tiket saat membuka atau mengirim aksi, jadi tidak perlu ganti perusahaan.
 */
class TicketFieldController extends Controller
{
    public function my(Request $request, CompanyContext $context, ItTeam $it): View
    {
        $user = $request->user();
        abort_unless($it->can($user, 'tickets.view'), 403);

        $companyIds = $it->scopeCompanyIds($user);
        $with = ['requester:id,name', 'visitBranch', 'company:id,code,name'];

        $mine = $context->unscoped(fn () => Ticket::query()->where('assignee_id', $user->getKey())->whereIn('company_id', $companyIds)
            ->where(fn ($q) => $q->whereIn('status', ['open', 'in_progress', 'blocked'])->orWhere(fn ($w) => $w->where('status', 'resolved')->where('resolved_at', '>=', now()->startOfDay())))
            ->with($with)->orderByRaw("case status when 'in_progress' then 0 when 'blocked' then 1 when 'open' then 2 else 3 end")->orderByRaw('visit_at is null')->orderBy('visit_at')->orderBy('id')->get());

        // Tiket baru yang belum ditugaskan, dari seluruh perusahaan yang dilayani.
        $unassigned = $it->can($user, 'tickets.update')
            ? $context->unscoped(fn () => Ticket::query()->where('status', 'open')->whereNull('assignee_id')->whereIn('company_id', $companyIds)
                ->with($with)->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 else 2 end")->latest('id')->limit(15)->get())
            : collect();

        return view('tickets.my', ['mine' => $mine, 'unassigned' => $unassigned, 'multi' => count($companyIds) > 1]);
    }

    public function work(Request $request, TicketScope $scope, int $id): View
    {
        $ticket = $scope->enter($request->user(), $id);
        Gate::authorize('view', $ticket);

        $ticket->load(['events.user:id,name', 'events.attachments']);

        return view('tickets.work', ['ticket' => $ticket, 'canWork' => Gate::allows('work', $ticket), 'canComment' => Gate::allows('comment', $ticket), 'canReopen' => Gate::allows('reopen', $ticket), 'now' => now()]);
    }

    public function arrive(Request $request, TicketScope $scope, ArriveTicket $arrive, int $id): JsonResponse
    {
        $ticket = $scope->enter($request->user(), $id);
        Gate::authorize('work', $ticket);

        $data = $request->validate([
            'uuid' => ['nullable', 'regex:/^[A-Za-z0-9-]{16,40}$/'], 'occurred_at' => ['nullable', 'date'], 'offline' => ['nullable', 'boolean'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'], 'lng' => ['nullable', 'numeric', 'between:-180,180'], 'accuracy_m' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ]);

        try {
            $arrive->handle($ticket, $request->user(), $data);
        } catch (TicketRuleException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Tiba di '.($ticket->visitBranch()->first()?->name ?? 'cabang').' tercatat.', 'arrived_at' => $ticket->arrived_at?->toIso8601String()]);
    }

    public function start(Request $request, TicketScope $scope, StartTicket $start, int $id): RedirectResponse
    {
        $ticket = $scope->enter($request->user(), $id);
        Gate::authorize('work', $ticket);
        $resumed = $ticket->status === 'blocked';

        return $this->run($ticket, fn () => $start->handle($ticket, $request->user()), $resumed ? 'Pengerjaan dilanjutkan. Durasi kerja dihitung lagi.' : 'Pengerjaan dimulai. Durasi mulai dihitung.');
    }

    public function block(Request $request, TicketScope $scope, BlockTicket $block, int $id): RedirectResponse
    {
        $ticket = $scope->enter($request->user(), $id);
        Gate::authorize('work', $ticket);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']], ['reason.required' => 'Tulis alasan kendala.', 'reason.max' => 'Alasan maksimal 1.000 karakter.']);

        return $this->run($ticket, fn () => $block->handle($ticket, $request->user(), $data['reason']), 'Kendala dicatat. Durasi kerja dijeda.', 'reason');
    }

    public function resolve(Request $request, TicketScope $scope, ResolveTicket $resolve, int $id): RedirectResponse
    {
        $ticket = $scope->enter($request->user(), $id);
        Gate::authorize('work', $ticket);
        $data = $request->validate(['resolution' => ['required', 'string', 'max:2000']], ['resolution.required' => 'Tulis tindakan atau solusi yang dilakukan.', 'resolution.max' => 'Maksimal 2.000 karakter.']);

        return $this->run($ticket, fn () => $resolve->handle($ticket, $request->user(), $data['resolution']), 'Tiket selesai. Pemohon diberi tahu.', 'resolution');
    }

    private function run(Ticket $ticket, \Closure $action, string $message, string $field = 'ticket'): RedirectResponse
    {
        try {
            $action();
        } catch (TicketRuleException $e) {
            return back()->withErrors([$e->field ?? $field => $e->getMessage()]);
        }

        return redirect()->route('tickets.work', $ticket->getKey())->with('status', $message);
    }
}
