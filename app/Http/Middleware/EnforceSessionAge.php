<?php

namespace App\Http\Middleware;

use App\Modules\Account\Support\SignIn;
use App\Modules\Activity\Support\ActivityLogger;
use App\Support\Enums\ActivityEvent;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends a sign-in after crm.security.session_max_hours, however active it is, so a stolen session
 * cookie or a shared computer left signed in has a hard expiry.
 */
class EnforceSessionAge
{
    public function __construct(private readonly ActivityLogger $logger) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $request->hasSession()) {
            return $next($request);
        }

        $session = $request->session();
        $started = $session->get(SignIn::STARTED_AT_KEY);
        $maxSeconds = max(1, config('crm.security.session_max_hours')) * 3600;

        if (! is_int($started)) {
            // Signed in by "Remember me" or before this check existed.
            $session->put(SignIn::STARTED_AT_KEY, now()->getTimestamp());

            return $next($request);
        }

        if (now()->getTimestamp() - $started < $maxSeconds) {
            return $next($request);
        }

        $this->logger->log(ActivityEvent::SessionExpired, 'Signed out automatically: the sign-in reached its '.config('crm.security.session_max_hours').'-hour limit.', companyId: false);

        Auth::guard('web')->logout();
        $session->invalidate();
        $session->regenerateToken();

        return redirect()->route('login')
            ->withErrors(['email' => 'For your security, please sign in again.'])
            ->with('error_title', 'Session ended');
    }
}
