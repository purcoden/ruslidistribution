<?php

namespace App\Modules\Activity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Activity\Models\ActivityLog;
use App\Modules\Organization\Models\CompanyUser;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use App\Support\UserAgent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Who did what, from where: the activity history of the current company.
 */
class ActivityLogController extends Controller
{
    private const EXPORT_LIMIT = 10000;

    public function __construct(private readonly CompanyContext $context) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('activity.view'), 403);

        $filters = $this->filters($request);
        $today = ActivityLog::query()->visibleTo($this->context->id())->where('created_at', '>=', now()->startOfDay());

        return view('activity.index', [
            'logs' => $this->query($filters)->latest('id')->paginate(25)->withQueryString(),
            'filters' => $filters,
            'users' => User::query()->whereIn('id', CompanyUser::query()->forActiveCompany()->select('user_id'))->orderBy('name')->pluck('name', 'id')->all(),
            'events' => ActivityEvent::options(),
            'canExport' => $request->user()->can('activity.export'),
            'summary' => [
                'Events today' => (clone $today)->count(),
                'Sign-ins today' => (clone $today)->where('event', ActivityEvent::Login)->count(),
                'Failed sign-ins today' => (clone $today)->whereIn('event', [ActivityEvent::LoginFailed, ActivityEvent::Lockout])->count(),
                'Access denied today' => (clone $today)->where('event', ActivityEvent::AccessDenied)->count(),
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        abort_unless($request->user()->can('activity.export'), 403);

        $query = $this->query($this->filters($request))->latest('id')->limit(self::EXPORT_LIMIT);

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel reads UTF-8
            fputcsv($out, ['Time', 'User', 'Email', 'Event', 'Description', 'IP address', 'Device', 'Request']);

            foreach ($query->lazy(500) as $log) {
                fputcsv($out, [
                    $log->created_at->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'),
                    $log->user_name, $log->user_email, $log->event->label(), $log->description,
                    $log->ip_address, UserAgent::describe($log->user_agent), trim($log->method.' '.$log->url),
                ]);
            }

            fclose($out);
        }, 'activity-log-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{q: ?string, user_id: ?int, event: ?string, from: ?string, to: ?string}
     */
    private function filters(Request $request): array
    {
        $v = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'user_id' => ['nullable', 'integer'],
            'event' => ['nullable', 'string', 'in:'.implode(',', array_keys(ActivityEvent::options()))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return [
            'q' => filled($v['q'] ?? null) ? trim($v['q']) : null,
            'user_id' => isset($v['user_id']) ? (int) $v['user_id'] : null,
            'event' => $v['event'] ?? null,
            'from' => $v['from'] ?? null,
            'to' => $v['to'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $f
     * @return Builder<ActivityLog>
     */
    private function query(array $f): Builder
    {
        $tz = config('app.timezone');

        return ActivityLog::query()->visibleTo($this->context->id())
            ->when($f['q'], function (Builder $q, string $term): void {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->where('description', 'like', $like)->orWhere('user_name', 'like', $like)->orWhere('user_email', 'like', $like)->orWhere('ip_address', 'like', $like));
            })
            ->when($f['user_id'], fn (Builder $q, int $id) => $q->where('user_id', $id))
            ->when($f['event'], fn (Builder $q, string $event) => $q->where('event', $event))
            ->when($f['from'], fn (Builder $q, string $d) => $q->where('created_at', '>=', Carbon::parse($d, $tz)->startOfDay()))
            ->when($f['to'], fn (Builder $q, string $d) => $q->where('created_at', '<=', Carbon::parse($d, $tz)->endOfDay()));
    }
}
