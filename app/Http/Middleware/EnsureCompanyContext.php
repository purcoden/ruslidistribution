<?php

namespace App\Http\Middleware;

use App\Support\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menentukan perusahaan aktif untuk pengguna yang sudah masuk dan memasangnya
 * ke CompanyContext. Pengguna tanpa keanggotaan aktif dikeluarkan.
 */
class EnsureCompanyContext
{
    public function __construct(private readonly CompanyContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Akun yang dinonaktifkan kehilangan akses seketika, termasuk sesi yang sedang berjalan.
        if (! $user->active) {
            return $this->logoutWith($request, 'Akun Anda dinonaktifkan. Hubungi administrator.');
        }

        $companies = $user->companies()->get();

        if ($companies->isEmpty()) {
            return $this->logoutWith($request, 'Akun Anda belum punya akses ke perusahaan mana pun. Hubungi administrator.');
        }

        $active = $companies->firstWhere('id', $request->session()->get('company_id')) ?? $companies->first();

        $request->session()->put('company_id', $active->getKey());
        $this->context->set($active);

        // Role dan izin bergantung pada perusahaan aktif: buang cache relasi dari konteks sebelumnya.
        $user->unsetRelation('roles')->unsetRelation('permissions');

        View::share('activeCompany', $active);
        View::share('userCompanies', $companies);

        // Kata sandi sementara (akun baru / direset admin) wajib diganti sebelum memakai sistem.
        if ($user->must_change_password && ! $request->routeIs('account.password.*', 'logout')) {
            return redirect()->route('account.password.edit');
        }

        return $next($request);
    }

    private function logoutWith(Request $request, string $message): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors(['email' => $message]);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->context->clear();
    }
}
