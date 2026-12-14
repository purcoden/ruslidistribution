<?php

namespace App\Modules\Account\Support;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Time-based one-time passwords (RFC 6238, compatible with Google Authenticator, Microsoft Authenticator,
 * 1Password and similar) plus single-use recovery codes.
 */
class TwoFactor
{
    private const WINDOW = 1; // accept the previous and next 30-second code for clock drift

    private const RECOVERY_CODES = 8;

    public function __construct(private readonly Google2FA $google2fa) {}

    public function newSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    public function qrSvg(User $user, string $secret): string
    {
        $uri = $this->google2fa->getQRCodeUrl(config('crm.security.two_factor_issuer'), $user->email, $secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd)))->writeString($uri);

        // Drop the XML prolog so the markup can be placed inline.
        return trim(preg_replace('/^<\?xml[^>]*>\s*/', '', $svg));
    }

    /**
     * Check a 6-digit code. Each code works once per user, so a code seen over someone's shoulder
     * (or replayed from a captured request) is useless.
     */
    public function verify(string $secret, string $code, int $userId): bool
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== 6) {
            return false;
        }

        $key = "two-factor:last-step:{$userId}";
        // 0 rather than null: with null the library returns true instead of the matched time step.
        $step = $this->google2fa->verifyKeyNewer($secret, $code, (int) Cache::get($key, 0), self::WINDOW);

        if ($step === false) {
            return false;
        }

        Cache::put($key, $step, now()->addMinutes(5));

        return true;
    }

    /**
     * @return list<string>
     */
    public function newRecoveryCodes(): array
    {
        return collect(range(1, self::RECOVERY_CODES))
            ->map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)))
            ->all();
    }

    /**
     * Use up a recovery code. Returns false when it doesn't match any unused code.
     */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $code = Str::lower(trim($code));
        $codes = $user->two_factor_recovery_codes ?? [];
        $match = collect($codes)->first(fn (string $stored) => hash_equals($stored, $code));

        if ($match === null) {
            return false;
        }

        $user->forceFill(['two_factor_recovery_codes' => array_values(array_diff($codes, [$match]))])->save();

        return true;
    }
}
