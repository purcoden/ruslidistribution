<?php

namespace App\Modules\Audit\Support;

use App\Models\User;
use App\Modules\Audit\Models\ActivityLog;
use App\Support\CompanyContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Pencatat aktivitas pengguna. Kegagalan mencatat tidak boleh mengganggu pekerjaan pengguna.
 */
final class Activity
{
    public function __construct(private readonly CompanyContext $context) {}

    /**
     * @param  array<string, mixed>  $meta
     */
    public function record(string $event, string $label, ?Request $request = null, ?User $user = null, ?int $status = null, array $meta = [], bool $withCompany = true): void
    {
        $request ??= request();

        try {
            ActivityLog::query()->create([
                'company_id' => $withCompany ? $this->context->id() : null,
                'user_id' => ($user ?? $request->user())?->getKey(),
                'event' => $event,
                'label' => mb_substr($label, 0, 250),
                'route' => $request->route()?->getName(),
                'method' => $request->method(),
                'path' => mb_substr('/'.ltrim($request->path(), '/'), 0, 250),
                'status' => $status,
                'ip' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 250),
                'meta' => $meta === [] ? null : $meta,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Log aktivitas gagal ditulis: '.$e->getMessage());
        }
    }

    /**
     * Nama kolom form yang dikirim (tanpa nilainya) dan parameter rute berupa id.
     *
     * @return array<string, mixed>
     */
    public function describe(Request $request): array
    {
        $hidden = config('activity.sensitive_fields');
        $meta = [];

        $params = collect($request->route()?->parameters() ?? [])->map(fn ($v) => is_object($v) && method_exists($v, 'getKey') ? $v->getKey() : (is_scalar($v) ? $v : null))->filter(fn ($v) => $v !== null);
        if ($params->isNotEmpty()) {
            $meta['params'] = $params->all();
        }

        $fields = array_values(array_diff(array_keys($request->except($hidden)), $hidden));
        $files = array_keys($request->allFiles());
        if ($fields !== []) {
            $meta['fields'] = array_slice($fields, 0, 40);
        }
        if ($files !== []) {
            $meta['files'] = $files;
        }

        return $meta;
    }
}
