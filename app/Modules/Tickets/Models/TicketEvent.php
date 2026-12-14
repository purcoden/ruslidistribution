<?php

namespace App\Modules\Tickets\Models;

use App\Models\User;
use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Riwayat tiket: dibuat, ditugaskan, mulai, kendala, lanjut, selesai, batal. */
class TicketEvent extends Model
{
    use BelongsToCompany;

    public const TYPES = [
        'created' => 'Tiket dibuat', 'assigned' => 'Ditugaskan', 'started' => 'Mulai dikerjakan', 'arrived' => 'Tiba di cabang', 'blocked' => 'Terkendala',
        'resumed' => 'Dilanjutkan', 'resolved' => 'Selesai dikerjakan', 'cancelled' => 'Dibatalkan',
        'comment' => 'Komentar', 'reopened' => 'Dibuka kembali',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class, 'event_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
