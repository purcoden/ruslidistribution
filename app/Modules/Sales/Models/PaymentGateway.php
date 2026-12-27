<?php

namespace App\Modules\Sales\Models;

use App\Modules\Organization\Models\Company;
use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * The Square, PayPal or Wise account a company gets paid into. Keys are encrypted with APP_KEY and never shown again.
 */
class PaymentGateway extends Model
{
    use BelongsToCompany;

    public const PROVIDERS = ['square' => 'Square', 'paypal' => 'PayPal', 'wise' => 'Wise'];

    protected $guarded = [];

    protected $hidden = ['credentials'];

    protected $attributes = ['sandbox' => false, 'credentials' => null, 'settings' => null];

    protected function casts(): array
    {
        return ['sandbox' => 'boolean', 'credentials' => 'encrypted:array', 'settings' => 'array'];
    }

    public static function of(Company|int $company, string $provider): ?self
    {
        return self::query()->where('company_id', $company instanceof Company ? $company->id : $company)->where('provider', $provider)->first();
    }

    /**
     * What customers can pay with at checkout, in the order of PROVIDERS.
     *
     * @return list<string>
     */
    public static function online(Company $company): array
    {
        $on = self::query()->where('company_id', $company->id)->get()->filter(fn (self $g) => $g->offers('online'))->pluck('provider')->all();

        return array_values(array_intersect(array_keys(self::PROVIDERS), $on));
    }

    /**
     * What the cashier can charge a card with, besides an EFTPOS machine of its own.
     *
     * @return array{scan: bool, terminal: bool}
     */
    public static function counter(Company $company): array
    {
        $square = self::of($company, 'square');

        return ['scan' => (bool) $square?->offers('counter'), 'terminal' => $square?->terminalDevice() !== null];
    }

    /** Switched on for "online" checkout or at the "counter". Test mode takes no real money, so a live site never offers it. */
    public function offers(string $where): bool
    {
        return (bool) $this->setting($where) && ! ($this->sandbox && app()->isProduction());
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings, $key, $default);
    }

    public function credential(string $key): string
    {
        return (string) ($this->credentials[$key] ?? '');
    }

    /** The paired Square Terminal. Square's sandbox has no real ones, so test mode uses its stand-in that always approves. */
    public function terminalDevice(): ?string
    {
        if ($this->provider !== 'square' || ! $this->offers('counter')) {
            return null;
        }

        return $this->sandbox ? '9fa747a2-25ff-48ee-b078-04381f7c828f' : $this->setting('terminal.device_id');
    }
}
