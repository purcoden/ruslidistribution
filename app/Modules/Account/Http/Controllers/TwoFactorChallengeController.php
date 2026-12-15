<?php

namespace App\Modules\Account\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Account\Support\SignIn;
use App\Modules\Account\Support\TwoFactor;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Support\Enums\ActivityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Second sign-in step for accounts with two-factor authentication. The pending sign-in lives in the
 * session for 5 minutes and allows 5 wrong codes, then the user starts again from the password.
 */
class TwoFactorChallengeController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    public function create(Request $request): View|RedirectResponse
    {
        if (! $this->pendingUser($request)) {
            return $this->restart($request);
        }

        return view('account.two-factor-challenge');
    }

    public function store(Request $request, TwoFactor $twoFactor, SignIn $signIn, ActivityLogger $logger, Notifier $notifier): RedirectResponse
    {
        $user = $this->pendingUser($request);

        if (! $user) {
            return $this->restart($request);
        }

        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:12', 'required_without:recovery_code'],
            'recovery_code' => ['nullable', 'string', 'max:32'],
        ], [
            'code.required_without' => 'Enter the 6-digit code from your authenticator app.',
        ]);

        $pending = $request->session()->get(SignIn::PENDING_KEY);
        $remember = (bool) $pending['remember'];

        if (filled($data['recovery_code'] ?? null)) {
            if ($twoFactor->useRecoveryCode($user, $data['recovery_code'])) {
                $left = count($user->two_factor_recovery_codes ?? []);
                $logger->log(ActivityEvent::RecoveryCodeUsed, "Used a recovery code to sign in ({$left} left).", user: $user, companyId: false);
                $notifier->user($user, 'Recovery code used', "A recovery code was used to sign in to your account. {$left} codes are left. If this wasn't you, change your password now.", 'security', route('account.security'));

                return $signIn->complete($request, $user, $remember, 'a recovery code');
            }

            return $this->fail($request, $user, $logger, 'recovery_code', 'That recovery code is not valid or has already been used.');
        }

        if ($twoFactor->verify($user->two_factor_secret, $data['code'], $user->getKey())) {
            return $signIn->complete($request, $user, $remember, 'two-factor authentication');
        }

        return $this->fail($request, $user, $logger, 'code', 'That code is not valid. Check the time on your phone and try the newest code.');
    }

    private function fail(Request $request, User $user, ActivityLogger $logger, string $field, string $message): RedirectResponse
    {
        $session = $request->session();
        $attempts = $session->get(SignIn::PENDING_KEY.'.attempts', 0) + 1;

        $logger->log(ActivityEvent::TwoFactorFailed, "Entered a wrong two-factor code (attempt {$attempts} of ".self::MAX_ATTEMPTS.').', user: $user, companyId: false);

        if ($attempts >= self::MAX_ATTEMPTS) {
            $session->forget(SignIn::PENDING_KEY);

            return redirect()->route('login')
                ->withErrors(['email' => 'Too many wrong codes. Please sign in again.'])
                ->with('error_title', 'Sign-in cancelled');
        }

        $session->put(SignIn::PENDING_KEY.'.attempts', $attempts);

        throw ValidationException::withMessages([$field => $message]);
    }

    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get(SignIn::PENDING_KEY);

        if (! is_array($pending) || ($pending['expires_at'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        $user = User::query()->whereKey($pending['user_id'] ?? null)->where('active', true)->first();

        return $user?->hasTwoFactor() ? $user : null;
    }

    private function restart(Request $request): RedirectResponse
    {
        $request->session()->forget(SignIn::PENDING_KEY);

        return redirect()->route('login')
            ->withErrors(['email' => 'Your sign-in timed out. Please enter your password again.'])
            ->with('error_title', 'Sign-in expired');
    }
}
