<?php

namespace App\Modules\Account\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Support\Enums\ActivityEvent;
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

    public function email(Request $request, ActivityLogger $logger): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:255']], ['email.required' => 'Please enter your email address.', 'email.email' => 'Please enter a valid email address.']);

        $user = User::query()->where('email', mb_strtolower($data['email']))->where('active', true)->first();

        $send = $user !== null && $user->companies()->exists();

        if ($send) {
            PasswordBroker::sendResetLink(['email' => $user->email]);
        }

        $email = mb_strtolower($data['email']);
        $logger->log(ActivityEvent::PasswordResetRequested, $send
            ? "Requested a password reset link for {$email}; the link was emailed."
            : "Requested a password reset link for {$email}; nothing was sent (no active account).", ['sent' => $send], user: $user, email: $email, companyId: false);

        return back()->with('status', 'If that email is registered, we\'ve sent a password reset link. Check your inbox and spam folder.');
    }

    public function show(Request $request, string $token): View
    {
        return view('account.reset-password', ['token' => $token, 'email' => (string) $request->query('email')]);
    }

    public function update(Request $request, ActivityLogger $logger, Notifier $notifier): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email:rfc'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], ['password.confirmed' => 'The password confirmation doesn\'t match.']);

        $user = User::query()->where('email', mb_strtolower($data['email']))->where('active', true)->first();

        $invalid = function () use ($logger, $user, $data, $request): RedirectResponse {
            $logger->log(ActivityEvent::PasswordResetFailed, 'Password reset link rejected for '.mb_strtolower($data['email']).' (invalid or expired).', user: $user, email: $data['email'], companyId: false);

            return back()->withInput($request->only('email'))->withErrors(['email' => 'This link is invalid or has expired. Please request a new one.']);
        };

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

        if ($status === PasswordBroker::PASSWORD_RESET) {
            $logger->log(ActivityEvent::PasswordReset, 'Reset their password using an emailed link; all sessions were signed out.', user: $user, companyId: false);
            $notifier->user($user, 'Your password was reset', 'Your password was reset using an emailed link. If this wasn\'t you, contact your administrator straight away.', 'security');
        }

        return $status === PasswordBroker::PASSWORD_RESET
            ? redirect()->route('login')->with('status', 'Please sign in with your new password.')->with('status_title', 'Password changed')
            : $invalid();
    }
}
