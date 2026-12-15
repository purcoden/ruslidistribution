<?php

namespace App\Modules\Account\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Account\Http\Requests\LoginRequest;
use App\Modules\Account\Support\SignIn;
use App\Modules\Activity\Support\ActivityLogger;
use App\Support\Enums\ActivityEvent;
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

    public function store(LoginRequest $request, SignIn $signIn): RedirectResponse
    {
        $user = $request->authenticate();
        $remember = $request->boolean('remember');

        if (! $user->hasTwoFactor()) {
            return $signIn->complete($request, $user, $remember);
        }

        // Password is right; the user is not signed in until the code is checked.
        $request->session()->regenerate();
        $request->session()->put(SignIn::PENDING_KEY, [
            'user_id' => $user->getKey(),
            'remember' => $remember,
            'expires_at' => now()->addMinutes(5)->getTimestamp(),
            'attempts' => 0,
        ]);

        return redirect()->route('two-factor.challenge');
    }

    public function destroy(Request $request, ActivityLogger $logger): RedirectResponse
    {
        $logger->log(ActivityEvent::Logout, 'Signed out.');
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'You have been signed out safely.')->with('status_title', 'Signed out');
    }
}
