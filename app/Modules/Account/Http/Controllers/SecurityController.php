<?php

namespace App\Modules\Account\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Account\Support\TwoFactor;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Support\Enums\ActivityEvent;
use App\Support\UserAgent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Account security: two-factor authentication, recovery codes and signed-in devices.
 * Every change that weakens or resets protection asks for the current password again.
 */
class SecurityController extends Controller
{
    private const SETUP_KEY = 'two_factor.setup_secret';

    public function __construct(
        private readonly TwoFactor $twoFactor,
        private readonly ActivityLogger $logger,
        private readonly Notifier $notifier,
    ) {}

    public function show(Request $request): View
    {
        $user = $request->user();
        $setupSecret = $user->hasTwoFactor() ? null : $this->setupSecret($request);

        return view('account.security', [
            'user' => $user,
            'setupSecret' => $setupSecret,
            'qrSvg' => $setupSecret ? $this->twoFactor->qrSvg($user, $setupSecret) : null,
            'recoveryCodes' => $request->session()->get('recovery_codes'),
            'recoveryLeft' => count($user->two_factor_recovery_codes ?? []),
            'sessions' => $this->sessions($request),
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        $this->confirmPassword($request);

        if ($request->user()->hasTwoFactor()) {
            return redirect()->route('account.security');
        }

        // Encrypted, because session rows are stored in plain text unless SESSION_ENCRYPT=true.
        $request->session()->put(self::SETUP_KEY, Crypt::encryptString($this->twoFactor->newSecret()));

        return redirect()->route('account.security')->with('status', 'Scan the QR code with your authenticator app, then enter the 6-digit code it shows.')->with('status_title', 'Almost done');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $user = $request->user();
        $secret = $this->setupSecret($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:12']], ['code.required' => 'Enter the 6-digit code from your authenticator app.']);

        if (! $secret || $user->hasTwoFactor()) {
            return redirect()->route('account.security');
        }

        if (! $this->twoFactor->verify($secret, $data['code'], $user->getKey())) {
            return back()->withErrors(['code' => 'That code is not valid. Make sure the time on your phone is set automatically, then try the newest code.'])->with('error_title', 'Code not accepted');
        }

        $codes = $this->twoFactor->newRecoveryCodes();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_recovery_codes' => $codes, 'two_factor_confirmed_at' => now()])->save();
        $request->session()->forget(self::SETUP_KEY);

        $this->logger->log(ActivityEvent::TwoFactorEnabled, 'Turned on two-factor authentication.');
        $this->notifier->user($user, 'Two-factor authentication is on', 'From now on, signing in needs a code from your authenticator app as well as your password.', 'security', route('account.security'));

        return redirect()->route('account.security')
            ->with('recovery_codes', $codes)
            ->with('status', 'Save your recovery codes somewhere safe. Each one can be used once if you lose your phone.')
            ->with('status_title', 'Two-factor is on');
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SETUP_KEY);

        return redirect()->route('account.security');
    }

    public function disable(Request $request): RedirectResponse
    {
        $this->confirmPassword($request);
        $user = $request->user();

        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();

        $this->logger->log(ActivityEvent::TwoFactorDisabled, 'Turned off two-factor authentication.');
        $this->notifier->user($user, 'Two-factor authentication is off', 'Your account is now protected by your password only. If this wasn\'t you, change your password and contact your administrator.', 'security', route('account.security'));

        return redirect()->route('account.security')->with('status', 'Signing in now needs your password only.')->with('status_title', 'Two-factor is off');
    }

    public function regenerateCodes(Request $request): RedirectResponse
    {
        $this->confirmPassword($request);
        $user = $request->user();
        abort_unless($user->hasTwoFactor(), 404);

        $codes = $this->twoFactor->newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes])->save();
        $this->logger->log(ActivityEvent::RecoveryCodesRegenerated, 'Created new recovery codes; the old ones no longer work.');

        return redirect()->route('account.security')
            ->with('recovery_codes', $codes)
            ->with('status', 'Your old recovery codes no longer work.')
            ->with('status_title', 'New recovery codes');
    }

    public function signOutOthers(Request $request): RedirectResponse
    {
        $password = $this->confirmPassword($request);
        $user = $request->user();

        Auth::logoutOtherDevices($password);

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->getKey())
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        $this->logger->log(ActivityEvent::OtherSessionsSignedOut, 'Signed out of all other devices.');

        return redirect()->route('account.security')->with('status', 'Every other browser and device has been signed out.')->with('status_title', 'Signed out elsewhere');
    }

    private function setupSecret(Request $request): ?string
    {
        $stored = $request->session()->get(self::SETUP_KEY);

        return is_string($stored) ? rescue(fn () => Crypt::decryptString($stored), null, false) : null;
    }

    private function confirmPassword(Request $request): string
    {
        return $request->validate(
            ['password' => ['required', 'string', 'current_password']],
            ['password.required' => 'Please enter your password.', 'password.current_password' => 'Your password is incorrect.'],
        )['password'];
    }

    /**
     * Signed-in browsers for this user. Only available with the database session driver.
     *
     * @return Collection<int, object>|null
     */
    private function sessions(Request $request): ?Collection
    {
        if (config('session.driver') !== 'database') {
            return null;
        }

        $cutoff = now()->subMinutes((int) config('session.lifetime'))->getTimestamp();

        return DB::table(config('session.table', 'sessions'))
            ->where('user_id', $request->user()->getKey())
            ->where('last_activity', '>=', $cutoff)
            ->orderByDesc('last_activity')
            ->limit(20)
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn (object $row) => (object) [
                'device' => UserAgent::describe($row->user_agent),
                'ip' => $row->ip_address,
                'current' => hash_equals($row->id, $request->session()->getId()),
                'last_active' => Carbon::createFromTimestamp($row->last_activity, config('app.timezone')),
            ]);
    }
}
