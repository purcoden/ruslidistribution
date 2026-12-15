<?php

namespace App\Modules\Account\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Support\Enums\ActivityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class PasswordController extends Controller
{
    public function edit(Request $request): View
    {
        return view('account.password', ['forced' => $request->user()->must_change_password]);
    }

    public function update(Request $request, ActivityLogger $logger, Notifier $notifier): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults(), 'different:current_password'],
        ], [
            'current_password.required' => 'Please enter your current password.',
            'current_password.current_password' => 'Your current password is incorrect.',
            'password.confirmed' => 'The password confirmation doesn\'t match.',
            'password.different' => 'Your new password must be different from the old one.',
        ]);

        $user = $request->user();
        $wasTemporary = $user->must_change_password;
        $user->forceFill(['password' => $data['password'], 'must_change_password' => false])->save();

        $logger->log(ActivityEvent::PasswordChanged, $wasTemporary ? 'Replaced their temporary password.' : 'Changed their own password.');
        $notifier->user($user, 'Your password was changed', 'Your password was changed and any other devices were signed out. If this wasn\'t you, contact your administrator straight away.', 'security');

        // Other devices must sign in again with the new password.
        Auth::logoutOtherDevices($data['password']);
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('status', 'Your new password is active. Other devices have been signed out.')->with('status_title', 'Password changed');
    }
}
