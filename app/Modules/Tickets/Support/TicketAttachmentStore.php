<?php

namespace App\Modules\Tickets\Support;

use App\Models\User;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Models\TicketAttachment;
use App\Modules\Tickets\Models\TicketEvent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Menyimpan lampiran tiket (JPG, PNG, PDF) di disk privat. Jenis berkas ditentukan dari isinya, bukan dari
 * nama berkas, dan nama aslinya hanya dipakai untuk tampilan.
 */
final class TicketAttachmentStore
{
    /** ekstensi => MIME hasil deteksi isi berkas */
    private const TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf'];

    /**
     * @param  iterable<UploadedFile>  $files
     * @return list<TicketAttachment>
     *
     * @throws TicketRuleException
     */
    public function store(Ticket $ticket, User $user, iterable $files, ?TicketEvent $event = null): array
    {
        $files = collect($files)->filter()->values();

        if ($files->count() > (int) config('tickets.attachments.max')) {
            throw new TicketRuleException('Maksimal '.config('tickets.attachments.max').' lampiran.', 'attachments');
        }

        $saved = [];

        foreach ($files as $file) {
            $saved[] = $this->one($ticket, $user, $file, $event);
        }

        return $saved;
    }

    private function one(Ticket $ticket, User $user, UploadedFile $file, ?TicketEvent $event): TicketAttachment
    {
        if (! $file->isValid() || $file->getSize() === false || $file->getSize() > (int) config('tickets.attachments.max_kb') * 1024) {
            throw new TicketRuleException('Lampiran tidak valid atau lebih dari '.((int) config('tickets.attachments.max_kb') / 1024).' MB.', 'attachments');
        }

        $extension = mb_strtolower($file->getClientOriginalExtension());
        $expected = self::TYPES[$extension] ?? null;
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());

        if ($expected === null || $mime !== $expected) {
            throw new TicketRuleException('Lampiran harus berupa JPG, PNG, atau PDF yang valid.', 'attachments');
        }

        $name = Str::uuid().'.'.($extension === 'jpeg' ? 'jpg' : $extension);
        $path = Storage::disk('local')->putFileAs('tickets/'.$ticket->company_id.'/'.$ticket->getKey(), $file, $name);

        $attachment = new TicketAttachment([
            'ticket_id' => $ticket->getKey(), 'event_id' => $event?->getKey(), 'user_id' => $user->getKey(), 'path' => $path,
            'original_name' => mb_substr(preg_replace('/[^\p{L}\p{N}._ -]/u', '', $file->getClientOriginalName()) ?: 'lampiran.'.$extension, 0, 150), 'mime' => $mime, 'size' => (int) $file->getSize(),
        ]);
        $attachment->save();

        return $attachment;
    }
}
