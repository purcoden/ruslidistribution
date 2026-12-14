<?php

namespace App\Modules\Visits\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Pipeline\Http\Requests\OpportunityRequest;
use App\Modules\Visits\Actions\CheckInVisit;
use App\Modules\Visits\Actions\CheckOutVisit;
use App\Modules\Visits\Actions\ReturnToOffice;
use App\Modules\Visits\Http\Requests\FieldRequest;
use App\Modules\Visits\Models\Visit;
use App\Modules\Visits\Support\VisitRuleException;
use App\Support\Enums\VisitOutcome;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Layar lapangan (mobile): check-in dengan GPS + foto kamera, check-out dengan laporan.
 */
class FieldController extends Controller
{
    public function checkIn(Request $request, Visit $visit): View|RedirectResponse
    {
        Gate::authorize('perform', $visit);

        if (! $visit->canCheckIn()) {
            return redirect()->route('visits.show', $visit)->withErrors(['visit' => 'Kunjungan ini belum bisa di-check-in.']);
        }

        return view('visits.field', $this->viewData($visit, 'in'));
    }

    public function checkOut(Request $request, Visit $visit): View|RedirectResponse
    {
        Gate::authorize('perform', $visit);

        if (! $visit->canCheckOut()) {
            return redirect()->route('visits.show', $visit)->withErrors(['visit' => 'Kunjungan ini belum check-in atau sudah selesai.']);
        }

        return view('visits.field', $this->viewData($visit, 'out'));
    }

    public function storeCheckIn(FieldRequest $request, Visit $visit, CheckInVisit $action): JsonResponse
    {
        Gate::authorize('perform', $visit);

        return $this->respond($visit, function () use ($request, $visit, $action): void {
            $action->handle($visit, $request->user(), $this->gps($request), $request->file('photo'));
        }, 'Check-in berhasil. Kunjungan dimulai.');
    }

    public function storeCheckOut(FieldRequest $request, Visit $visit, CheckOutVisit $action): JsonResponse
    {
        Gate::authorize('perform', $visit);

        return $this->respond($visit, function () use ($request, $visit, $action): void {
            $action->handle($visit, $request->user(), $this->gps($request), $request->safe()->only([
                'outcome', 'services', 'summary', 'obstacles', 'needs_special_rate', 'wants_quotation', 'next_follow_up_on',
            ]));

            foreach ((array) $request->file('attachments', []) as $file) {
                $visit->attachments()->create([
                    'path' => $file->store('visit-attachments/'.$visit->getKey(), 'local'),
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 190),
                    'mime' => (string) $file->getMimeType(),
                    'size' => (int) $file->getSize(),
                ]);
            }
        }, 'Check-out berhasil. Laporan tersimpan.');
    }

    public function returnToOffice(FieldRequest $request, Visit $visit, ReturnToOffice $action): JsonResponse
    {
        Gate::authorize('perform', $visit);

        return $this->respond($visit, function () use ($request, $visit, $action): void {
            $action->handle($visit, $request->user(), $this->gps($request));
        }, 'Selamat datang kembali. Kunjungan ditutup.');
    }

    /**
     * @param  \Closure(): void  $work
     */
    private function respond(Visit $visit, \Closure $work, string $message): JsonResponse
    {
        try {
            $work();
        } catch (VisitRuleException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => [$e->field ?? 'visit' => [$e->getMessage()]]], 422);
        }

        session()->flash('status', $message);

        return response()->json(['message' => $message, 'redirect' => route('visits.show', $visit)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function gps(FieldRequest $request): array
    {
        return [
            'lat' => (float) $request->input('lat'),
            'lng' => (float) $request->input('lng'),
            'accuracy_m' => $request->filled('accuracy_m') ? (float) $request->input('accuracy_m') : null,
            'client_time' => $request->input('client_time'),
            'device_id' => $request->input('device_id'),
            'occurred_at' => $request->input('occurred_at'),
            'offline' => $request->boolean('offline'),
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(Visit $visit, string $mode): array
    {
        $visit->load('customer');

        return [
            'visit' => $visit,
            'mode' => $mode,
            'radius' => (int) config('crm.visits.radius_m'),
            'services' => OpportunityRequest::SERVICES,
            'outcomes' => VisitOutcome::cases(),
        ];
    }
}
