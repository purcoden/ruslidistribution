<?php

namespace App\Modules\Tickets\Models;

use App\Models\User;
use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Organization\Models\Branch;
use App\Support\Concerns\BelongsToCompany;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tiket kendala IT dari karyawan. Perubahan status dan durasi hanya lewat Action.
 *
 * Durasi kerja = jumlah segmen "dikerjakan"; waktu terkendala (menunggu vendor/sparepart dsb.) dihitung terpisah.
 */
#[Fillable(['branch_id', 'requester_id', 'title', 'category', 'priority', 'description', 'location', 'contact_phone', 'onsite', 'visit_branch_id', 'visit_at'])]
class Ticket extends Model
{
    use Auditable, BelongsToCompany;

    public const CATEGORIES = [
        'pc' => 'PC / Laptop', 'network' => 'Jaringan / Internet', 'email' => 'Email', 'system' => 'Sistem / Aplikasi',
        'printer' => 'Printer / Perangkat', 'account' => 'Akun / Akses', 'other' => 'Lainnya',
    ];

    public const PRIORITIES = ['low' => 'Rendah', 'normal' => 'Normal', 'high' => 'Tinggi', 'urgent' => 'Mendesak'];

    public const STATUSES = ['open' => 'Baru', 'in_progress' => 'Dikerjakan', 'blocked' => 'Terkendala', 'resolved' => 'Selesai', 'cancelled' => 'Dibatalkan'];

    protected $attributes = ['status' => 'open', 'category' => 'other', 'priority' => 'normal', 'work_seconds' => 0, 'blocked_seconds' => 0, 'block_count' => 0];

    protected function casts(): array
    {
        return [
            'onsite' => 'boolean', 'visit_at' => 'datetime', 'arrived_at' => 'datetime', 'assigned_at' => 'datetime', 'started_at' => 'datetime', 'work_started_at' => 'datetime',
            'blocked_at' => 'datetime', 'resolved_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScopes();
    }

    /** Cabang yang dikunjungi staf IT (untuk tiket onsite). */
    public function visitBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'visit_branch_id')->withoutGlobalScopes();
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class)->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(TicketEvent::class)->orderBy('occurred_at')->orderBy('id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['open', 'in_progress', 'blocked'], true);
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }

    public function priorityLabel(): string
    {
        return self::PRIORITIES[$this->priority] ?? $this->priority;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Detik kerja, termasuk segmen yang sedang berjalan. */
    public function workSeconds(?\DateTimeInterface $now = null): int
    {
        $running = $this->work_started_at ? max(0, (int) $this->work_started_at->diffInSeconds($now ?? now(), true)) : 0;

        return (int) $this->work_seconds + $running;
    }

    /** Detik terkendala, termasuk kendala yang sedang berlangsung. */
    public function blockedSeconds(?\DateTimeInterface $now = null): int
    {
        $running = $this->blocked_at ? max(0, (int) $this->blocked_at->diffInSeconds($now ?? now(), true)) : 0;

        return (int) $this->blocked_seconds + $running;
    }

    // ---- SLA (target waktu menurut prioritas; lihat config/tickets.php) ----

    public function responseDueAt(): CarbonInterface
    {
        return $this->created_at->copy()->addMinutes((int) config('tickets.sla.'.$this->priority.'.response', 240));
    }

    public function resolveDueAt(): CarbonInterface
    {
        return $this->created_at->copy()->addMinutes((int) config('tickets.sla.'.$this->priority.'.resolve', 1440));
    }

    /** Mulai dikerjakan setelah batas respons, atau belum dikerjakan padahal batas sudah lewat. */
    public function responseBreached(?\DateTimeInterface $now = null): bool
    {
        if ($this->status === 'cancelled') {
            return false;
        }

        return $this->started_at ? $this->started_at->gt($this->responseDueAt()) : ($now ? Carbon::instance($now) : now())->gt($this->responseDueAt());
    }

    /** Selesai setelah batas, atau belum selesai padahal batas sudah lewat. */
    public function resolveBreached(?\DateTimeInterface $now = null): bool
    {
        if ($this->status === 'cancelled') {
            return false;
        }

        return $this->resolved_at ? $this->resolved_at->gt($this->resolveDueAt()) : ($now ? Carbon::instance($now) : now())->gt($this->resolveDueAt());
    }

    /** Tiket yang masih berjalan dan sudah melewati salah satu batas SLA. */
    public function slaBreached(): bool
    {
        return $this->isOpen() && ($this->responseBreached() || $this->resolveBreached());
    }

    /** Detik perjalanan: berangkat (mulai) sampai tiba di cabang. */
    public function travelSeconds(): ?int
    {
        return $this->arrived_at && $this->started_at ? max(0, (int) $this->started_at->diffInSeconds($this->arrived_at, true)) : null;
    }

    /** Detik dari tiket dibuat sampai pertama dikerjakan. */
    public function responseSeconds(): ?int
    {
        return $this->started_at ? max(0, (int) $this->created_at->diffInSeconds($this->started_at, true)) : null;
    }

    /** Detik dari tiket dibuat sampai selesai. */
    public function totalSeconds(): ?int
    {
        return $this->resolved_at ? max(0, (int) $this->created_at->diffInSeconds($this->resolved_at, true)) : null;
    }
}
