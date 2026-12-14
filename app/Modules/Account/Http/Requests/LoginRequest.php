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
    private const MAX_ATTEMPTS = 5;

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
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'Please enter your email address.',
            'email.email' => 'Please enter a valid email address.',
            'password.required' => 'Please enter your password.',
        ];
    }

    /**
     * Sign in, rate limited per email and IP address. Inactive accounts are rejected
     * with the same message as a wrong password.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $credentials = [
            'email' => $this->string('email')->lower()->toString(),
            'password' => $this->string('password')->toString(),
            'active' => true,
        ];

        if (! Auth::attempt($credentials, $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey(), 60);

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

        RateLimiter::clear($this->throttleKey());
    }

    private function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());
        $this->recordLockout($seconds);

        throw ValidationException::withMessages([
            'email' => "Too many sign-in attempts. Please try again in {$seconds} seconds.",
        ]);
    }

    private function recordLockout(int $seconds): void
    {
        $email = $this->string('email')->lower()->toString();
        $known = $this->knownUser();

        app(ActivityLogger::class)->log(ActivityEvent::Lockout, "Sign-in blocked for {$email} after too many failed attempts.", ['retry_after_seconds' => $seconds], user: $known, email: $email, companyId: false);

        // Notify once per lockout window, not on every blocked attempt.
        if ($known === null || ! Cache::add('lockout-notified:'.$this->throttleKey(), true, $seconds)) {
            return;
        }

        $notifier = app(Notifier::class);
        $body = "Too many failed sign-in attempts for {$email} from IP {$this->ip()}. Sign-in is paused for ".ceil($seconds / 60).' min.';

        $notifier->user($known, 'Sign-in attempts blocked', $body.' If this wasn\'t you, change your password.', 'security');

        foreach ($known->companies()->pluck('companies.id') as $companyId) {
            $notifier->administratorsOf($companyId, 'Sign-in attempts blocked', $body, 'security', route('activity.index', ['q' => $email]), $known);
        }
    }

    private function knownUser(): ?User
    {
        return User::query()->where('email', $this->string('email')->lower()->toString())->first();
    }

    private function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')->toString()).'|'.$this->ip());
    }
}
