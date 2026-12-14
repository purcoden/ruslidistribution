<?php

namespace App\Modules\Visits\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Visits\Models\Visit;
use App\Modules\Visits\Support\VisitReportDrafter;
use App\Modules\Visits\Support\VisitRuleException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;

/** Draf laporan kunjungan dari catatan bebas (Gemini). Tidak menyimpan apa pun. */
class VisitReportDraftController extends Controller
{
    public function __invoke(Request $request, Visit $visit, VisitReportDrafter $drafter): JsonResponse
    {
        Gate::authorize('perform', $visit);
        abort_unless($visit->canCheckOut(), 422, 'Kunjungan ini belum check-in atau sudah selesai.');

        $data = $request->validate(['notes' => ['required', 'string', 'min:15', 'max:3000']], [
            'notes.required' => 'Tulis catatan singkat dulu.', 'notes.min' => 'Catatan terlalu singkat. Tulis minimal satu dua kalimat.', 'notes.max' => 'Catatan maksimal 3000 karakter.',
        ]);

        if (! $drafter->enabled()) {
            return response()->json(['message' => 'Fitur draf AI belum diaktifkan.'], 503);
        }

        // Kuota harian per pengguna supaya biaya terkendali.
        $key = 'ai-visit-draft:'.$request->user()->getKey();
        $limit = (int) config('services.gemini.daily_limit');

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            return response()->json(['message' => "Kuota draf AI hari ini ($limit kali) sudah habis. Isi laporan secara manual."], 429);
        }

        try {
            $draft = $drafter->draft($data['notes'], $visit->purpose);
        } catch (VisitRuleException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }

        RateLimiter::hit($key, 86400);

        return response()->json(['draft' => $draft]);
    }
}
