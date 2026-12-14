<?php

namespace App\Modules\Account\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\Support\Activity;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Lupa kata sandi lewat email. Tanggapan selalu sama agar alamat yang terdaftar tidak bisa ditebak;
 * hanya akun aktif dengan akses ke minimal satu perusahaan yang benar-benar dikirimi tautan.
 */
class PasswordResetController extends Controller
{
    public function request(): View
    {
        return view('account.forgot-password');
    }

    public function email(Request $request, Activity $activity): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:255']], ['email.required' => 'Isi email Anda.', 'email.email' => 'Format email tidak valid.']);

        $user = User::query()->where('email', mb_strtolower($data['email']))->where('active', true)->first();
        $activity->record('password_reset', 'Meminta tautan atur ulang kata sandi', $request, $user, 302, ['email' => mb_substr(mb_strtolower($data['email']), 0, 190)], false);

        if ($user !== null && $user->companies()->exists()) {
            PasswordBroker::sendResetLink(['email' => $user->email]);
        }

        return back()->with('status', 'Jika email terdaftar, tautan atur ulang kata sandi sudah dikirim. Periksa kotak masuk dan folder spam.');
    }

    public function show(Request $request, string $token): View
    {
        return view('account.reset-password', ['token' => $token, 'email' => (string) $request->query('email')]);
    }

    public function update(Request $request, Activity $activity): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email:rfc'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], ['password.confirmed' => 'Konfirmasi kata sandi tidak cocok.']);

        $invalid = fn () => back()->withInput($request->only('email'))->withErrors(['email' => 'Tautan tidak valid atau sudah kedaluwarsa. Minta tautan baru.']);

        $user = User::query()->where('email', mb_strtolower($data['email']))->where('active', true)->first();

        if ($user === null || ! $user->companies()->exists()) {
            return $invalid();
        }

        $status = PasswordBroker::reset(
            ['email' => $user->email, 'password' => $data['password'], 'password_confirmation' => $data['password_confirmation'] ?? null, 'token' => $data['token']],
            function (User $user, string $password): void {
                $user->forceFill(['password' => $password, 'must_change_password' => false, 'remember_token' => Str::random(60)])->save();

                // Semua sesi lama (termasuk milik pihak yang mencuri kata sandi lama) berakhir.
                if (config('session.driver') === 'database') {
                    DB::table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();
                }

                event(new PasswordReset($user));
            },
        );

        $activity->record($status === PasswordBroker::PASSWORD_RESET ? 'password_reset' : 'password_reset_failed', $status === PasswordBroker::PASSWORD_RESET ? 'Kata sandi diatur ulang lewat email' : 'Atur ulang kata sandi gagal', $request, $user, 302, ['email' => mb_substr($user->email, 0, 190)], false);

        return $status === PasswordBroker::PASSWORD_RESET
            ? redirect()->route('login')->with('status', 'Kata sandi diganti. Silakan masuk dengan kata sandi baru.')
            : $invalid();
    }
}
