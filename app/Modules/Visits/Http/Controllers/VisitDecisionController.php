<?php

namespace App\Modules\Visits\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Organization\Support\Access;
use App\Modules\Visits\Actions\AnswerVisitClarification;
use App\Modules\Visits\Actions\DecideVisitApproval;
use App\Modules\Visits\Actions\RequestVisitClarification;
use App\Modules\Visits\Actions\ReviewVisit;
use App\Modules\Visits\Models\Visit;
use App\Modules\Visits\Support\VisitRuleException;
use App\Modules\Visits\Support\WeeklyPlan;
use App\Support\Enums\VisitApproval;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Keputusan supervisor: menyetujui jadwal dan mereview kunjungan yang ditandai sistem.
 */
class VisitDecisionController extends Controller
{
    public function approval(Request $request, Visit $visit, DecideVisitApproval $action): RedirectResponse
    {
        Gate::authorize('decide', $visit);

        $data = $request->validate(['decision' => ['required', 'in:approve,reject'], 'note' => ['nullable', 'string', 'max:255']]);

        try {
            $action->handle($visit, $request->user(), $data['decision'] === 'approve', $data['note'] ?? null);
        } catch (VisitRuleException $e) {
            return back()->withErrors([$e->field ?? 'decision' => $e->getMessage()]);
        }

        return back()->with('status', $data['decision'] === 'approve' ? 'Jadwal disetujui.' : 'Jadwal ditolak.');
    }

    /**
     * Keputusan massal atas rencana mingguan satu sales: semua kunjungan yang masih menunggu pada minggu itu.
     */
    public function plan(Request $request, DecideVisitApproval $action, Access $access): RedirectResponse
    {
        Gate::authorize('viewAny', Visit::class);

        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'week' => ['required', 'regex:/^\d{4}-W\d{2}$/'],
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $approve = $data['decision'] === 'approve';
        if (! $approve && blank($data['note'] ?? null)) {
            return back()->withErrors(['note' => 'Tulis alasan penolakan.']);
        }

        $start = WeeklyPlan::parseWeek($data['week']);
        $visits = $access->scopeVisible(Visit::query(), $request->user(), 'user_id')
            ->where('user_id', $data['user_id'])
            ->where('approval', VisitApproval::Pending->value)
            ->whereBetween('scheduled_at', [$start, $start->endOfWeek()])
            ->get();

        $decided = 0;
        foreach ($visits as $visit) {
            if (! Gate::allows('decide', $visit)) {
                continue;
            }
            try {
                $action->handle($visit, $request->user(), $approve, $data['note'] ?? null);
                $decided++;
            } catch (VisitRuleException) {
                // sudah diputuskan oleh orang lain; lewati
            }
        }

        if ($decided === 0) {
            return back()->withErrors(['decision' => 'Tidak ada jadwal yang bisa Anda putuskan pada rencana ini.']);
        }

        return back()->with('status', $decided.' jadwal '.($approve ? 'disetujui.' : 'ditolak.'));
    }

    public function clarify(Request $request, Visit $visit, RequestVisitClarification $action): RedirectResponse
    {
        Gate::authorize('decide', $visit);

        $data = $request->validate(['note' => ['required', 'string', 'max:500']], ['note.required' => 'Tulis hal yang perlu dijelaskan sales.']);

        try {
            $action->handle($visit, $request->user(), $data['note']);
        } catch (VisitRuleException $e) {
            return back()->withErrors([$e->field ?? 'note' => $e->getMessage()]);
        }

        return back()->with('status', 'Permintaan klarifikasi dikirim ke sales.');
    }

    public function answer(Request $request, Visit $visit, AnswerVisitClarification $action): RedirectResponse
    {
        Gate::authorize('perform', $visit);

        $data = $request->validate(['reply' => ['required', 'string', 'max:1000']], ['reply.required' => 'Tulis penjelasan Anda.']);

        try {
            $action->handle($visit, $request->user(), $data['reply']);
        } catch (VisitRuleException $e) {
            return back()->withErrors([$e->field ?? 'reply' => $e->getMessage()]);
        }

        return back()->with('status', 'Penjelasan terkirim ke supervisor.');
    }

    public function review(Request $request, Visit $visit, ReviewVisit $action): RedirectResponse
    {
        Gate::authorize('decide', $visit);

        $data = $request->validate(['decision' => ['required', 'in:validate,reject'], 'note' => ['nullable', 'string', 'max:255']]);

        try {
            $action->handle($visit, $request->user(), $data['decision'] === 'validate', $data['note'] ?? null);
        } catch (VisitRuleException $e) {
            return back()->withErrors([$e->field ?? 'decision' => $e->getMessage()]);
        }

        return back()->with('status', $data['decision'] === 'validate' ? 'Kunjungan divalidasi.' : 'Kunjungan ditolak.');
    }
}
