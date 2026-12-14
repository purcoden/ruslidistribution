<?php

namespace App\Modules\Audit\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Export\XlsxExport;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Organization\Models\CompanyUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AuditLogController extends Controller
{
    private const EXPORT_LIMIT = 5000;

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('audit_logs.view'), 403);

        $filters = $this->filters($request);

        return view('audit.index', [
            'logs' => $this->query($filters)->with('user:id,name')->latest('id')->paginate(40)->withQueryString(),
            'filters' => $filters,
            'users' => User::query()->whereIn('id', CompanyUser::query()->forActiveCompany()->pluck('user_id'))->orderBy('name')->get(['id', 'name']),
            'types' => AuditLog::query()->distinct()->orderBy('auditable_type')->pluck('auditable_type')->mapWithKeys(fn ($t) => [$t => class_basename($t)]),
            'canExport' => $request->user()->can('audit_logs.export'),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        abort_unless($request->user()->can('audit_logs.export'), 403);

        $logs = $this->query($this->filters($request))->with('user:id,name')->latest('id')->limit(self::EXPORT_LIMIT)->get();

        return XlsxExport::table('audit-log-'.now()->format('Ymd-His').'.xlsx', 'Laporan Audit Log', ['Maksimal '.number_format(self::EXPORT_LIMIT, 0, ',', '.').' catatan terbaru'], ['Waktu', 'Pengguna', 'Aksi', 'Objek', 'ID', 'IP', 'Sebelum', 'Sesudah'],
            $logs->map(fn (AuditLog $l) => [
                $l->created_at->format('Y-m-d H:i:s'), $l->user?->name, $l->action, class_basename($l->auditable_type), $l->auditable_id, $l->ip_address,
                json_encode($l->old_values, JSON_UNESCAPED_UNICODE), json_encode($l->new_values, JSON_UNESCAPED_UNICODE),
            ]));
    }

    /**
     * @return array{user_id: ?int, action: ?string, type: ?string, from: ?string, to: ?string}
     */
    private function filters(Request $request): array
    {
        $v = $request->validate([
            'user_id' => ['nullable', 'integer'], 'action' => ['nullable', 'string', 'max:40'], 'type' => ['nullable', 'string', 'max:190'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return ['user_id' => $v['user_id'] ?? null, 'action' => $v['action'] ?? null, 'type' => $v['type'] ?? null, 'from' => $v['from'] ?? null, 'to' => $v['to'] ?? null];
    }

    /**
     * @param  array<string, mixed>  $f
     * @return Builder<AuditLog>
     */
    private function query(array $f)
    {
        return AuditLog::query()
            ->when($f['user_id'], fn ($q, $v) => $q->where('user_id', $v))
            ->when($f['action'], fn ($q, $v) => $q->where('action', $v))
            ->when($f['type'], fn ($q, $v) => $q->where('auditable_type', $v))
            ->when($f['from'], fn ($q, $v) => $q->where('created_at', '>=', $v.' 00:00:00'))
            ->when($f['to'], fn ($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'));
    }
}
