<?php

namespace App\Modules\Activity\Support;

use App\Models\User;
use App\Modules\Activity\Models\ActivityLog;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Writes the activity history. A failure to log must never break the user's action.
 * Each request is flagged once logged, so RecordActivity knows the controller already handled it.
 */
final class ActivityLogger
{
    private const FLAG = 'activity.recorded';

    /**
     * @param  array<string, mixed>  $properties
     * @param  int|false|null  $companyId  null = current company, false = no company
     */
    public function log(ActivityEvent $event, string $description, array $properties = [], ?User $user = null, ?string $email = null, int|false|null $companyId = null): ?ActivityLog
    {
        $request = request();
        $request->attributes->set(self::FLAG, true);
        $user ??= $request->user();

        try {
            return ActivityLog::query()->create([
                'company_id' => $companyId === false ? null : ($companyId ?? app(CompanyContext::class)->id()),
                'user_id' => $user?->getKey(),
                'user_name' => $user?->name,
                'user_email' => $user?->email ?? ($email !== null ? mb_strtolower(mb_substr($email, 0, 255)) : null),
                'event' => $event,
                'description' => mb_substr($description, 0, 500),
                'properties' => $properties === [] ? null : $properties,
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 255) ?: null,
                'method' => $request->method(),
                'url' => mb_substr('/'.ltrim($request->path(), '/'), 0, 255),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Could not write activity log: '.$e->getMessage());

            return null;
        }
    }

    public function wasRecorded(Request $request): bool
    {
        return (bool) $request->attributes->get(self::FLAG, false);
    }
}
