<?php

namespace App\Modules\Audit\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Export\XlsxExport;
use App\Modules\Audit\Models\ActivityLog;
use App\Modules\Organization\Models\CompanyUser;
use App\Support\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Log aktivitas pengguna di perusahaan aktif: semua aksi tulis, masuk/keluar, unduhan, dan akses ditolak.
 */
class ActivityLogController extends Controller
{
    private const EXPORT_LIMIT = 5000;

    public const EVENTS = [
        'login' => 'Masuk', 'logout' => 'Keluar', 'login_failed' => 'Gagal masuk', 'login_blocked' => 'Login diblokir',
        'action' => 'Aksi', 'failed' => 'Aksi gagal', 'download' => 'Unduhan', 'forbidden' => 'Akses ditolak', 'password_reset' => 'Reset kata sandi', 'password_reset_failed' => 'Reset gagal',
    ];

    public function __construct(private readonly CompanyContext $context) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('audit_logs.view'), 403);

        $filters = $this->filters($request);

        return view('audit.activity', [
            'logs' => $this->query($filters)->with('user:id,name')->latest('id')->paginate(40)->withQueryString(),
            'filters' => $filters,
            'users' => User::query()->whereIn('id', CompanyUser::query()->forActiveCompany()->pluck('user_id'))->orderBy('name')->get(['id', 'name']),
            'events' => self::EVENTS,
            'canExport' => $request->user()->can('audit_logs.export'),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        abort_unless($request->user()->can('audit_logs.export'), 403);

        $logs = $this->query($this->filters($request))->with('user:id,name')->latest('id')->limit(self::EXPORT_LIMIT)->get();

        return XlsxExport::table('log-aktivitas-'.now()->format('Ymd-His').'.xlsx', 'Laporan Log Aktivitas', ['Maksimal '.number_format(self::EXPORT_LIMIT, 0, ',', '.').' catatan terbaru'], ['Waktu', 'Pengguna', 'Kejadian', 'Aktivitas', 'Metode', 'Alamat', 'Status', 'IP', 'Perangkat'],
            $logs->map(fn (ActivityLog $l) => [
                $l->created_at->format('Y-m-d H:i:s'), $l->user?->name ?? ($l->meta['email'] ?? ''), self::EVENTS[$l->event] ?? $l->event, $l->label, $l->method, $l->path, $l->status, $l->ip, $l->user_agent,
            ]));
    }

    /**
     * @return array{user_id: ?int, event: ?string, q: ?string, from: ?string, to: ?string}
     */
    private function filters(Request $request): array
    {
        $v = $request->validate([
            'user_id' => ['nullable', 'integer'], 'event' => ['nullable', 'in:'.implode(',', array_keys(self::EVENTS))],
            'q' => ['nullable', 'string', 'max:100'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return ['user_id' => $v['user_id'] ?? null, 'event' => $v['event'] ?? null, 'q' => $v['q'] ?? null, 'from' => $v['from'] ?? null, 'to' => $v['to'] ?? null];
    }

    /**
     * Kejadian perusahaan ini, ditambah masuk/keluar/gagal masuk anggotanya (yang belum punya perusahaan aktif).
     *
     * @param  array<string, mixed>  $f
     * @return Builder<ActivityLog>
     */
    private function query(array $f)
    {
        $companyId = $this->context->id();
        $members = CompanyUser::query()->where('company_id', $companyId)->pluck('user_id');
        $emails = User::query()->whereIn('id', $members)->pluck('email')->all();

        return ActivityLog::query()
            ->where(fn ($q) => $q->where('company_id', $companyId)
                ->orWhere(fn ($w) => $w->whereNull('company_id')->where(fn ($x) => $x->whereIn('user_id', $members)->orWhereIn('meta->email', $emails))))
            ->when($f['user_id'], fn ($q, $v) => $q->where('user_id', $v))
            ->when($f['event'], fn ($q, $v) => $q->where('event', $v))
            ->when($f['q'], fn ($q, $v) => $q->where('label', 'like', '%'.addcslashes($v, '%_\\').'%'))
            ->when($f['from'], fn ($q, $v) => $q->where('created_at', '>=', $v.' 00:00:00'))
            ->when($f['to'], fn ($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'));
    }
}
