<?php

namespace App\Modules\Customers\Models;

use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['company_id', 'code', 'status', 'notes'])]
class CustomerProfile extends Model
{
    use BelongsToCompany;

    public const STATUSES = ['active' => 'Active', 'blocked' => 'Blocked'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Next free code such as "C00012".
     */
    public static function nextCode(int $companyId): string
    {
        $numbers = self::query()->where('company_id', $companyId)->where('code', 'like', 'C%')->pluck('code')
            ->map(fn (string $code) => ctype_digit(substr($code, 1)) ? (int) substr($code, 1) : 0);

        return 'C'.str_pad((string) ($numbers->max() + 1), 5, '0', STR_PAD_LEFT);
    }
}
