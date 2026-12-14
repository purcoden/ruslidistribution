<?php

namespace App\Modules\Messenger\Models;

use App\Models\User;
use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tugas pengantaran dokumen / urusan luar kantor untuk messenger. Perubahan status hanya lewat Action.
 */
#[Fillable(['branch_id', 'requested_by', 'title', 'kind', 'priority', 'notes', 'proof', 'due_at'])]
class MessengerTask extends Model
{
    use Auditable, BelongsToCompany;

    public const KINDS = ['document' => 'Antar dokumen', 'bank' => 'Urusan bank', 'other' => 'Urusan lain'];

    public const STATUSES = [
        'requested' => 'Menunggu penugasan', 'assigned' => 'Ditugaskan', 'in_progress' => 'Berjalan',
        'completed' => 'Selesai', 'postponed' => 'Dijadwalkan ulang', 'cancelled' => 'Dibatalkan',
    ];

    protected $attributes = ['status' => 'requested', 'kind' => 'document', 'priority' => 'normal'];

    protected function casts(): array
    {
        return [
            'proof' => 'array', 'due_at' => 'datetime', 'assigned_at' => 'datetime', 'started_at' => 'datetime',
            'returned_at' => 'datetime', 'completed_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScopes();
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function stops(): HasMany
    {
        return $this->hasMany(MessengerStop::class, 'task_id')->orderBy('seq');
    }

    public function events(): HasMany
    {
        return $this->hasMany(MessengerEvent::class, 'task_id')->orderBy('occurred_at')->orderBy('id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** @return array{photo: bool, receiver: bool, signature: bool} */
    public function proofRules(): array
    {
        return ($this->proof ?? []) + ['photo' => true, 'receiver' => true, 'signature' => false];
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['requested', 'assigned', 'in_progress'], true);
    }

    /** Semua titik sudah selesai atau gagal sehingga tinggal kembali ke kantor. */
    public function readyToReturn(): bool
    {
        return $this->status === 'in_progress' && $this->returned_at === null
            && $this->stops->isNotEmpty() && $this->stops->every(fn (MessengerStop $s) => in_array($s->status, ['done', 'failed'], true));
    }

    public function isLate(): bool
    {
        return $this->isOpen() && $this->due_at !== null && $this->due_at->isPast();
    }
}
