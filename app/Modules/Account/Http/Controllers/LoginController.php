<?php

namespace App\Modules\Account\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Account\Http\Requests\LoginRequest;
use App\Modules\Activity\Models\ActivityLog;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Support\Enums\ActivityEvent;
use App\Support\UserAgent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('account.login');
    }

    public function store(LoginRequest $request, ActivityLogger $logger, Notifier $notifier): RedirectResponse
    {
        $request->authenticate();
        $request->session()->regenerate();

        $user = $request->user();
        $ip = (string) $request->ip();
        $device = UserAgent::describe($request->userAgent());
        $newIp = $user->last_login_at !== null
            && ! ActivityLog::query()->where('user_id', $user->getKey())->where('event', ActivityEvent::Login)->where('ip_address', $ip)->exists();

        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $ip])->save();
        $logger->log(ActivityEvent::Login, "Signed in using {$device}.", ['remember' => $request->boolean('remember')], companyId: false);

        if ($newIp) {
            $notifier->user($user, 'New sign-in to your account', "Your account was signed in from a new IP address ({$ip}) using {$device}. If this wasn't you, change your password straight away.", 'security', route('account.password.edit'));
        }

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request, ActivityLogger $logger): RedirectResponse
    {
        $logger->log(ActivityEvent::Logout, 'Signed out.');
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
