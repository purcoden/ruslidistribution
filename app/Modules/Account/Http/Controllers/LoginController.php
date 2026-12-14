<?php

namespace App\Modules\Account\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Account\Http\Requests\LoginRequest;
use App\Modules\Audit\Support\Activity;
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

    public function store(LoginRequest $request, Activity $activity): RedirectResponse
    {
        $request->authenticate();
        $request->session()->regenerate();

        $activity->record('login', 'Masuk ke sistem', $request, $request->user(), 302, [], false);

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request, Activity $activity): RedirectResponse
    {
        $activity->record('logout', 'Keluar dari sistem', $request, $request->user(), 302, [], false);

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
