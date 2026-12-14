<?php

namespace App\Modules\Campaigns\Models;

use App\Support\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Alamat yang tidak boleh dikirimi lagi (berhenti berlangganan, balasan STOP, bounce).
 */
#[Fillable(['channel', 'address', 'reason'])]
class Suppression extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    public static function normalise(string $channel, string $address): string
    {
        return $channel === 'email' ? mb_strtolower(trim($address)) : preg_replace('/\D+/', '', $address);
    }

    public static function add(string $channel, string $address, string $reason): void
    {
        self::query()->firstOrCreate(
            ['channel' => $channel, 'address' => self::normalise($channel, $address)],
            ['reason' => $reason],
        );
    }

    public static function blocks(string $channel, string $address): bool
    {
        return self::query()->where('channel', $channel)->where('address', self::normalise($channel, $address))->exists();
    }
}
