<?php

namespace App\Modules\Tickets\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tickets\Models\TicketAttachment;
use App\Modules\Tickets\Support\TicketScope;
use App\Support\CompanyContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Lampiran tiket disimpan privat dan hanya dilayani untuk yang boleh melihat tiketnya. */
class TicketFileController extends Controller
{
    public function show(Request $request, TicketScope $scope, CompanyContext $context, int $id): StreamedResponse
    {
        $row = $context->unscoped(fn () => TicketAttachment::query()->whereKey($id)->first(['id', 'ticket_id']));
        abort_if($row === null, 404);

        // Pasang konteks perusahaan tiketnya (tim IT melayani seluruh grup), lalu periksa hak melihat tiket.
        $ticket = $scope->enter($request->user(), (int) $row->ticket_id);
        Gate::authorize('view', $ticket);

        $attachment = TicketAttachment::query()->where('ticket_id', $ticket->getKey())->findOrFail($id);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        $inline = $attachment->isImage();

        return Storage::disk('local')->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=3600',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.addcslashes($attachment->original_name, '"\\').'"',
        ]);
    }
}
