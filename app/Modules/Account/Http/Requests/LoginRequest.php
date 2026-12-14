<?php

namespace App\Modules\Account\Http\Requests;

use App\Models\User;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Support\Enums\ActivityEvent;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /** Quick retries from one browser: email + IP. */
    private const PAIR_ATTEMPTS = 5;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'Please enter your email address.',
            'email.email' => 'Please enter a valid email address.',
            'email.max' => 'Incorrect email or password.',
            'password.required' => 'Please enter your password.',
            'password.max' => 'Incorrect email or password.',
        ];
    }

    /**
     * Check the email and password without signing in (two-factor may still be required).
     *
     * Three limits apply: email + IP (fast retries), the account (guessing one account from many
     * addresses) and the IP address (trying many accounts from one address). Unknown emails,
     * inactive accounts and wrong passwords get the same message and take the same time
     * (the guard runs inside a timebox).
     *
     * @throws ValidationException
     */
    public function authenticate(): User
    {
        $this->ensureIsNotRateLimited();

        $credentials = [
            'email' => $this->email(),
            'password' => $this->string('password')->toString(),
            'active' => true,
        ];

        $guard = Auth::guard('web');

        if (! $guard->validate($credentials)) {
            $this->recordFailure();

            $known = $this->knownUser();
            $reason = match (true) {
                $known === null => 'no account uses this email',
                ! $known->active => 'the account is deactivated',
                default => 'incorrect password',
            };
            app(ActivityLogger::class)->log(ActivityEvent::LoginFailed, "Failed sign-in for {$credentials['email']}: {$reason}.", user: $known, email: $credentials['email'], companyId: false);

            throw ValidationException::withMessages([
                'email' => 'Incorrect email or password.',
            ]);
        }

        RateLimiter::clear($this->pairKey());
        RateLimiter::clear($this->accountKey());

        return $guard->getLastAttempted();
    }

    private function recordFailure(): void
    {
        $limits = config('crm.security.login');

        RateLimiter::hit($this->pairKey(), 60);
        RateLimiter::hit($this->accountKey(), $limits['per_account_minutes'] * 60);
        RateLimiter::hit($this->ipKey(), $limits['per_ip_minutes'] * 60);
    }

    private function ensureIsNotRateLimited(): void
    {
        $limits = config('crm.security.login');
        $blocked = collect([
            $this->pairKey() => self::PAIR_ATTEMPTS,
            $this->accountKey() => $limits['per_account'],
            $this->ipKey() => $limits['per_ip'],
        ])->filter(fn (int $max, string $key) => RateLimiter::tooManyAttempts($key, $max));

        if ($blocked->isEmpty()) {
            return;
        }

        event(new Lockout($this));

        $seconds = $blocked->keys()->map(fn (string $key) => RateLimiter::availableIn($key))->max();
        $this->recordLockout($seconds, $blocked->keys()->first());

        $wait = $seconds > 90 ? ceil($seconds / 60).' minutes' : "{$seconds} seconds";

        throw ValidationException::withMessages([
            'email' => "Too many sign-in attempts. Please try again in {$wait}.",
        ]);
    }

    private function recordLockout(int $seconds, string $key): void
    {
        $email = $this->email();
        $known = $this->knownUser();
        $scope = match ($key) {
            $this->accountKey() => 'account',
            $this->ipKey() => 'ip',
            default => 'device',
        };

        app(ActivityLogger::class)->log(ActivityEvent::Lockout, "Sign-in blocked for {$email} after too many failed attempts ({$scope} limit).", ['retry_after_seconds' => $seconds, 'limit' => $scope], user: $known, email: $email, companyId: false);

        // Notify once per lockout window, not on every blocked attempt.
        if ($known === null || ! Cache::add('lockout-notified:'.$key, true, $seconds)) {
            return;
        }

        $notifier = app(Notifier::class);
        $body = "Too many failed sign-in attempts for {$email} from IP {$this->ip()}. Sign-in is paused for ".ceil($seconds / 60).' min.';

        $notifier->user($known, 'Sign-in attempts blocked', $body.' If this wasn\'t you, change your password and turn on two-factor authentication.', 'security', route('account.security'));

        foreach ($known->companies()->pluck('companies.id') as $companyId) {
            $notifier->administratorsOf($companyId, 'Sign-in attempts blocked', $body, 'security', route('activity.index', ['q' => $email]), $known);
        }
    }

    private function knownUser(): ?User
    {
        return User::query()->where('email', $this->email())->first();
    }

    private function email(): string
    {
        return Str::lower(Str::limit($this->string('email')->trim()->toString(), 255, ''));
    }

    private function pairKey(): string
    {
        return 'login:'.Str::transliterate($this->email().'|'.$this->ip());
    }

    private function accountKey(): string
    {
        return 'login-account:'.sha1($this->email());
    }

    private function ipKey(): string
    {
        return 'login-ip:'.$this->ip();
    }
}
