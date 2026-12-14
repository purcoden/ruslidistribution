<?php

namespace App\Modules\Visits\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Visits\Models\Visit;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Foto bukti disimpan di disk privat dan hanya dilayani lewat rute berotorisasi.
 */
class VisitPhotoController extends Controller
{
    public function show(Visit $visit): StreamedResponse
    {
        Gate::authorize('view', $visit);

        $path = $visit->gpsLogs()->where('kind', 'in')->where('accepted', true)->whereNotNull('photo_path')->value('photo_path');

        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, 'check-in.jpg', [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
