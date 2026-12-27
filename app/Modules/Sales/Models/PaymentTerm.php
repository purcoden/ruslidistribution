<?php

namespace App\Modules\Sales\Models;

use App\Support\BelongsToCompany;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * When an invoice is due: x days after the invoice, x days after the end of the invoice's month (EOM), or
 * paid before delivery.
 */
#[Fillable(['name', 'type', 'days', 'is_default', 'active', 'sort'])]
class PaymentTerm extends Model
{
    use BelongsToCompany;

    public const TYPES = [
        'days' => 'Days after the invoice',
        'eom' => 'Days after the end of the month',
        'prepaid' => 'Paid before delivery (COD)',
    ];

    private const DEFAULTS = [
        ['COD', 'prepaid', 0], ['0 days', 'days', 0], ['7 days', 'days', 7], ['14 days', 'days', 14], ['30 days', 'days', 30], ['30 days EOM', 'eom', 30],
    ];

    protected function casts(): array
    {
        return ['days' => 'integer', 'is_default' => 'boolean', 'active' => 'boolean'];
    }

    public static function createDefaults(int $companyId): void
    {
        if (DB::table('payment_terms')->where('company_id', $companyId)->exists()) {
            return;
        }

        foreach (self::DEFAULTS as $i => [$name, $type, $days]) {
            DB::table('payment_terms')->insert([
                'company_id' => $companyId, 'name' => $name, 'type' => $type, 'days' => $days, 'is_default' => $name === '14 days',
                'active' => true, 'sort' => $i, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public static function defaultFor(int $companyId): ?self
    {
        return self::query()->where('company_id', $companyId)->where('is_default', true)->first();
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }

    public function dueDate(CarbonInterface $invoiceDate): CarbonInterface
    {
        return match ($this->type) {
            'eom' => $invoiceDate->copy()->endOfMonth()->startOfDay()->addDays($this->days),
            'prepaid' => $invoiceDate->copy()->startOfDay(),
            default => $invoiceDate->copy()->startOfDay()->addDays($this->days),
        };
    }

    public function description(): string
    {
        return match ($this->type) {
            'eom' => "Due {$this->days} days after the end of the invoice month",
            'prepaid' => 'Paid before delivery',
            default => $this->days === 0 ? 'Due on the invoice date' : "Due {$this->days} days after the invoice",
        };
    }
}
