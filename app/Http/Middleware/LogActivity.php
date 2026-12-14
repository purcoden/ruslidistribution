<?php

namespace App\Http\Middleware;

use App\Modules\Audit\Support\Activity;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mencatat tiap aksi pengguna yang sudah masuk: semua permintaan tulis (POST/PUT/PATCH/DELETE),
 * unduhan data sensitif, dan akses yang ditolak (403). Dijalankan setelah respons dibuat agar status
 * hasilnya ikut tercatat, selagi perusahaan aktif masih terpasang.
 */
class LogActivity
{
    public function __construct(private readonly Activity $activity) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->user() === null) {
            return $response;
        }

        $route = (string) $request->route()?->getName();

        if (in_array($route, config('activity.ignore'), true)) {
            return $response;
        }

        $status = $response->getStatusCode();
        $write = ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);

        if ($status === 403) {
            $this->activity->record('forbidden', 'Akses ditolak: '.$this->label($route, $request), $request, null, $status, $this->activity->describe($request));
        } elseif ($write) {
            // Validasi gagal / aturan bisnis menolak (kembali dengan galat) bukan aksi yang berhasil.
            $failed = $status >= 400 || ($request->hasSession() && $request->session()->get('errors')?->any());
            $this->activity->record($failed ? 'failed' : 'action', $this->label($route, $request).($failed ? ' (gagal)' : ''), $request, null, $status, $this->activity->describe($request));
        } elseif (in_array($route, config('activity.audited_gets'), true) && $status < 400) {
            $this->activity->record('download', $this->label($route, $request), $request, null, $status, $this->activity->describe($request));
        }

        return $response;
    }

    private function label(string $route, Request $request): string
    {
        return (config('activity.labels')[$route] ?? null) ?? ($route !== '' ? $route : $request->method().' '.$request->path());
    }
}
