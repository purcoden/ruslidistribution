<?php

namespace App\Modules\Tickets\Models;

use App\Models\User;
use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lampiran tiket atau komentar: foto, screenshot, atau PDF. Disimpan privat dan dilayani lewat controller. */
class TicketAttachment extends Model
{
    use BelongsToCompany;

    protected $guarded = [];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }
}
