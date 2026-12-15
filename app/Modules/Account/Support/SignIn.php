<?php

namespace App\Modules\Account\Support;

use App\Models\User;
use App\Modules\Activity\Models\ActivityLog;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Support\Enums\ActivityEvent;
use App\Support\UserAgent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The last step of every sign-in (password only, or password + two-factor code).
 */
class SignIn
{
    public const PENDING_KEY = 'login.two_factor';

    public const STARTED_AT_KEY = 'auth.started_at';

    public function __construct(private readonly ActivityLogger $logger, private readonly Notifier $notifier) {}

    public function complete(Request $request, User $user, bool $remember, ?string $method = null): RedirectResponse
    {
        Auth::guard('web')->login($user, $remember);

        $session = $request->session();
        $session->forget(self::PENDING_KEY);
        $session->regenerate();
        $session->put(self::STARTED_AT_KEY, now()->getTimestamp());

        $ip = (string) $request->ip();
        $device = UserAgent::describe($request->userAgent());
        $newIp = $user->last_login_at !== null
            && ! ActivityLog::query()->where('user_id', $user->getKey())->where('event', ActivityEvent::Login)->where('ip_address', $ip)->exists();

        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $ip])->save();

        $how = $method ? " with {$method}" : '';
        $this->logger->log(ActivityEvent::Login, "Signed in{$how} using {$device}.", ['remember' => $remember, 'two_factor' => $method !== null], $user, companyId: false);

        if ($newIp) {
            $this->notifier->user($user, 'New sign-in to your account', "Your account was signed in from a new IP address ({$ip}) using {$device}. If this wasn't you, change your password straight away.", 'security', route('account.security'));
        }

        return redirect()->intended(route('dashboard'))
            ->with('status', 'Welcome back, '.strtok($user->name, ' ').'.')
            ->with('status_title', 'Signed in');
    }
}
