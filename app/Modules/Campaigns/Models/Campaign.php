<?php

namespace App\Modules\Campaigns\Models;

use App\Models\User;
use App\Modules\Audit\Concerns\Auditable;
use App\Support\Concerns\BelongsToCompany;
use App\Support\Enums\CampaignChannel;
use App\Support\Enums\CampaignStatus;
use Database\Factories\CampaignFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

#[Fillable(['branch_id', 'owner_id', 'name', 'channel', 'subject_variants', 'preheader', 'blocks', 'body', 'wa_number_id', 'wa_template', 'wa_language', 'wa_params', 'audience'])]
class Campaign extends Model
{
    /** @use HasFactory<CampaignFactory> */
    use Auditable, BelongsToCompany, HasFactory;

    protected $attributes = ['status' => 'draft'];

    protected static function newFactory(): CampaignFactory
    {
        return CampaignFactory::new();
    }

    protected function casts(): array
    {
        return [
            'channel' => CampaignChannel::class,
            'status' => CampaignStatus::class,
            'subject_variants' => 'array',
            'blocks' => 'array',
            'wa_params' => 'array',
            'audience' => 'array',
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function waNumber(): BelongsTo
    {
        return $this->belongsTo(WaNumber::class);
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class);
    }

    public function hasEmailContent(): bool
    {
        return filled($this->blocks) || filled($this->body);
    }

    /** Email terjadwal masih boleh diubah isinya sampai sejam sebelum waktu kirim. */
    public function canEditContent(): bool
    {
        return $this->isEditable() || ($this->channel === CampaignChannel::Email && $this->status === CampaignStatus::Scheduled && $this->scheduled_at !== null && now()->lt($this->scheduled_at->subHour()));
    }

    public function contentLockAt(): ?Carbon
    {
        return $this->status === CampaignStatus::Scheduled && $this->scheduled_at ? Carbon::instance($this->scheduled_at->subHour()) : null;
    }

    public function isEditable(): bool
    {
        return $this->status === CampaignStatus::Draft;
    }
}
