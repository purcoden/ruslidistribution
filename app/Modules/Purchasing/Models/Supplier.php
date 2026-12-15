<?php

namespace App\Modules\Purchasing\Models;

use App\Support\Abn;
use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\Intl\Countries;

/**
 * A supplier of one company, local or overseas. Deactivated rather than deleted.
 */
#[Fillable([
    'code', 'name', 'abn', 'country', 'currency', 'contact_name', 'email', 'phone',
    'address_line', 'city', 'state', 'postcode', 'payment_terms_days', 'notes', 'active',
])]
class Supplier extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'payment_terms_days' => 'integer',
        ];
    }

    public function isLocal(): bool
    {
        return $this->country === 'AU';
    }

    public function countryName(): string
    {
        return Countries::exists((string) $this->country) ? Countries::getName($this->country, 'en') : (string) $this->country;
    }

    public function formattedAbn(): ?string
    {
        return $this->abn ? Abn::format($this->abn) : null;
    }

    /**
     * @return list<string>
     */
    public function addressLines(): array
    {
        $locality = trim(implode(' ', array_filter([$this->city, $this->state, $this->postcode])));

        return array_values(array_filter([$this->address_line, $locality, $this->isLocal() ? null : $this->countryName()]));
    }

    /**
     * Next free code such as "S0007".
     */
    public static function nextCode(int $companyId): string
    {
        $numbers = self::query()->where('company_id', $companyId)->where('code', 'like', 'S%')->pluck('code')
            ->map(fn (string $code) => ctype_digit(substr($code, 1)) ? (int) substr($code, 1) : 0);

        return 'S'.str_pad((string) ($numbers->max() + 1), 4, '0', STR_PAD_LEFT);
    }
}
