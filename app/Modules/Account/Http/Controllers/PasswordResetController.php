<?php

namespace App\Modules\Account\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Password reset by email. The response is always the same so registered addresses can't be guessed;
 * only active accounts with access to at least one company are actually sent a link.
 */
class PasswordResetController extends Controller
{
    public function request(): View
    {
        return view('account.forgot-password');
    }

    public function email(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:255']], ['email.required' => 'Please enter your email address.', 'email.email' => 'Please enter a valid email address.']);

        $user = User::query()->where('email', mb_strtolower($data['email']))->where('active', true)->first();

        if ($user !== null && $user->companies()->exists()) {
            PasswordBroker::sendResetLink(['email' => $user->email]);
        }

        return back()->with('status', 'If that email is registered, we\'ve sent a password reset link. Check your inbox and spam folder.');
    }

    public function show(Request $request, string $token): View
    {
        return view('account.reset-password', ['token' => $token, 'email' => (string) $request->query('email')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email:rfc'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], ['password.confirmed' => 'The password confirmation doesn\'t match.']);

        $invalid = fn () => back()->withInput($request->only('email'))->withErrors(['email' => 'This link is invalid or has expired. Please request a new one.']);

        $user = User::query()->where('email', mb_strtolower($data['email']))->where('active', true)->first();

        if ($user === null || ! $user->companies()->exists()) {
            return $invalid();
        }

        $status = PasswordBroker::reset(
            ['email' => $user->email, 'password' => $data['password'], 'password_confirmation' => $data['password_confirmation'] ?? null, 'token' => $data['token']],
            function (User $user, string $password): void {
                $user->forceFill(['password' => $password, 'must_change_password' => false, 'remember_token' => Str::random(60)])->save();

                // End every old session, including any held by someone who stole the old password.
                if (config('session.driver') === 'database') {
                    DB::table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();
                }

                event(new PasswordReset($user));
            },
        );

        return $status === PasswordBroker::PASSWORD_RESET
            ? redirect()->route('login')->with('status', 'Password changed. Please sign in with your new password.')
            : $invalid();
    }
}
