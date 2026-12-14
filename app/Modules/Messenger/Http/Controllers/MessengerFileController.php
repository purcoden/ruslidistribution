<?php

namespace App\Modules\Messenger\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Messenger\Models\MessengerStop;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Foto dan tanda tangan bukti disimpan privat dan hanya dilayani untuk yang boleh melihat tugasnya. */
class MessengerFileController extends Controller
{
    public function photo(MessengerStop $stop): StreamedResponse
    {
        return $this->serve($stop, $stop->photo_path, 'image/jpeg', 'bukti.jpg');
    }

    public function signature(MessengerStop $stop): StreamedResponse
    {
        return $this->serve($stop, $stop->signature_path, 'image/png', 'tanda-tangan.png');
    }

    private function serve(MessengerStop $stop, ?string $path, string $mime, string $name): StreamedResponse
    {
        Gate::authorize('view', $stop->task);
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, $name, ['Content-Type' => $mime, 'Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }
}
