<?php

namespace App\Modules\Visits\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Visits\Models\Visit;
use App\Modules\Visits\Models\VisitAttachment;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lampiran laporan kunjungan disimpan di disk privat dan hanya dilayani untuk yang boleh melihat kunjungannya.
 */
class VisitAttachmentController extends Controller
{
    public function show(Visit $visit, VisitAttachment $attachment): StreamedResponse
    {
        Gate::authorize('view', $visit);
        abort_unless((int) $attachment->visit_id === (int) $visit->getKey() && Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
