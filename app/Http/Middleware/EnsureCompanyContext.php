<?php

namespace App\Http\Middleware;

use App\Modules\Activity\Support\ActivityLogger;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the current company for a signed-in user and sets it on
 * CompanyContext. Users without an active membership are signed out.
 */
class EnsureCompanyContext
{
    public function __construct(private readonly CompanyContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Deactivated accounts lose access immediately, including sessions already in progress.
        if (! $user->active) {
            return $this->logoutWith($request, 'Your account has been deactivated. Please contact your administrator.', 'account deactivated');
        }

        $companies = $user->companies()->get();

        if ($companies->isEmpty()) {
            return $this->logoutWith($request, 'Your account doesn\'t have access to any company yet. Please contact your administrator.', 'no access to any company');
        }

        $active = $companies->firstWhere('id', $request->session()->get('company_id')) ?? $companies->first();

        $request->session()->put('company_id', $active->getKey());
        $this->context->set($active);

        // Roles and permissions depend on the current company: drop relations cached under a previous context.
        $user->unsetRelation('roles')->unsetRelation('permissions');

        View::share('activeCompany', $active);
        View::share('userCompanies', $companies);

        // A temporary password (new account or admin reset) must be changed before using the system.
        if ($user->must_change_password && ! $request->routeIs('account.password.*', 'logout')) {
            return redirect()->route('account.password.edit');
        }

        return $next($request);
    }

    private function logoutWith(Request $request, string $message, string $reason): Response
    {
        app(ActivityLogger::class)->log(ActivityEvent::Logout, "Signed out automatically ({$reason}).", companyId: false);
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
