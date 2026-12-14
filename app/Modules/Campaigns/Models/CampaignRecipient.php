<?php

namespace App\Modules\Campaigns\Models;

use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Models\Customer;
use App\Support\Concerns\BelongsToCompany;
use App\Support\Enums\RecipientStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['campaign_id', 'customer_id', 'contact_id', 'address', 'name', 'subject_idx', 'token'])]
class CampaignRecipient extends Model
{
    use BelongsToCompany;

    protected $attributes = ['status' => 'pending', 'subject_idx' => 0];

    protected function casts(): array
    {
        return [
            'status' => RecipientStatus::class,
            'queued_at' => 'datetime',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
            'clicked_at' => 'datetime',
            'replied_at' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /**
     * Maju ke status lebih tinggi saja (Sampai tidak menimpa Dibaca) dan isi waktunya sekali.
     */
    public function advanceTo(RecipientStatus $to, ?\DateTimeInterface $at = null): bool
    {
        if ($to->rank() <= $this->status->rank() && $this->status !== RecipientStatus::Failed) {
            return false;
        }

        $column = match ($to) {
            RecipientStatus::Sent => 'sent_at', RecipientStatus::Delivered => 'delivered_at',
            RecipientStatus::Read => 'read_at', RecipientStatus::Replied => 'replied_at',
            default => null,
        };

        $this->status = $to;

        if ($column && $this->{$column} === null) {
            $this->{$column} = $at ?? now();
        }

        // Pesan yang sudah dibaca/dibalas pasti sudah sampai.
        if ($to->rank() >= RecipientStatus::Delivered->rank() && $this->delivered_at === null) {
            $this->delivered_at = $at ?? now();
        }
        if ($to->rank() >= RecipientStatus::Sent->rank() && $this->sent_at === null) {
            $this->sent_at = $at ?? now();
        }

        $this->save();

        return true;
    }
}
