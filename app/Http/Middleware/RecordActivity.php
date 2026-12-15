<?php

namespace App\Http\Middleware;

use App\Modules\Activity\Support\ActivityLogger;
use App\Support\Enums\ActivityEvent;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;

/**
 * Safety net for the activity log: any signed-in write request the controller didn't log itself
 * (including ones rejected by validation) and every "access denied" response is recorded here.
 */
class RecordActivity
{
    /** Routes that are too noisy to log (notification reads). */
    private const IGNORE = ['notifications.read-all', 'notifications.open', 'notifications.feed'];

    private const LABELS = [
        'users.store' => 'add a user',
        'users.update' => 'update a user',
        'users.reset-password' => 'reset a user\'s password',
        'roles.store' => 'create a role',
        'roles.update' => 'update role permissions',
        'roles.destroy' => 'delete a role',
        'companies.update' => 'update the company profile',
        'company.switch' => 'switch company',
        'account.password.update' => 'change their password',
    ];

    public function __construct(private readonly ActivityLogger $logger) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $route = (string) $request->route()?->getName();

        if ($request->user() === null || $this->logger->wasRecorded($request) || in_array($route, self::IGNORE, true)) {
            return $response;
        }

        $what = self::LABELS[$route] ?? $request->method().' /'.ltrim($request->path(), '/');

        if ($response->getStatusCode() === 403) {
            $this->logger->log(ActivityEvent::AccessDenied, 'Access denied while trying to '.(isset(self::LABELS[$route]) ? $what : 'open '.$what).'.', ['status' => 403]);
        } elseif (! $request->isMethodSafe()) {
            $errors = $request->hasSession() ? $request->session()->get('errors') : null;
            $first = $errors instanceof ViewErrorBag ? $errors->getBag('default')->first() : null;

            $first
                ? $this->logger->log(ActivityEvent::Rejected, 'Tried to '.$what.' but it was rejected: '.$first, ['status' => $response->getStatusCode()])
                : $this->logger->log(ActivityEvent::Other, 'Submitted a request to '.$what.'.', ['status' => $response->getStatusCode()]);
        }

        return $response;
    }
}
