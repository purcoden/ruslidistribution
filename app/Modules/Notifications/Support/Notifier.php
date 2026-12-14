<?php

namespace App\Modules\Notifications\Support;

use App\Models\User;
use App\Modules\Notifications\Models\NotificationMute;
use App\Modules\Organization\Models\CompanyUser;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Notifications\AppNotification;
use App\Support\CompanyContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Pintu tunggal pengirim notifikasi dalam aplikasi. Kegagalan mengirim notifikasi tidak boleh
 * menggagalkan proses bisnis yang memicunya: dicatat ke log lalu dilewati.
 */
final class Notifier
{
    public function __construct(private readonly CompanyContext $context, private readonly Access $access) {}

    /**
     * @param  User|iterable<User|null>|null  $recipients
     * @param  string  $url  jalur relatif, mis. /visits/12
     */
    public function send(User|iterable|null $recipients, string $type, string $title, ?string $body = null, ?string $url = null, ?int $exceptUserId = null): int
    {
        $companyId = $this->context->id();

        if ($companyId === null || $recipients === null) {
            return 0;
        }

        $users = collect($recipients instanceof User ? [$recipients] : $recipients)->filter()
            ->unique(fn (User $u) => $u->getKey())
            ->reject(fn (User $u) => $exceptUserId !== null && $u->getKey() === $exceptUserId)
            ->filter(fn (User $u) => $u->active);

        // Pengguna boleh membisukan jenis tertentu (kecuali permintaan persetujuan yang wajib).
        if (NotificationTypes::mutable($type) && $users->isNotEmpty()) {
            $muted = NotificationMute::query()->where('type', $type)->whereIn('user_id', $users->map->getKey())->pluck('user_id')->flip();
            $users = $users->reject(fn (User $u) => $muted->has($u->getKey()));
        }

        $sent = 0;

        foreach ($users as $user) {
            try {
                $user->notify(new AppNotification($companyId, $type, $title, $body, $this->safeUrl($url)));
                $sent++;
            } catch (\Throwable $e) {
                Log::warning('Notifikasi gagal dikirim: '.$e->getMessage(), ['user_id' => $user->getKey(), 'type' => $type]);
            }
        }

        return $sent;
    }

    /**
     * Pengguna aktif di perusahaan aktif yang boleh memutuskan ($permission), bukan level Own,
     * dan menangani cabang tersebut (anggota tanpa cabang menangani semua).
     *
     * @return Collection<int, User>
     */
    public function approvers(string $permission, ?int $branchId = null): Collection
    {
        $companyId = $this->context->id();

        return CompanyUser::query()->where('company_id', $companyId)->where('active', true)
            ->when($branchId !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhere('branch_id', $branchId)))
            ->with('user')->get()
            ->map(fn (CompanyUser $m) => $m->user)
            ->filter(function (User $u) use ($permission): bool {
                // Role/izin bergantung pada perusahaan aktif: buang cache relasi lebih dulu.
                $u->unsetRelation('roles')->unsetRelation('permissions');

                return $u->active && $u->can($permission) && $this->access->levelFor($u) !== AccessLevel::Own;
            })->values();
    }

    /**
     * Hanya jalur internal yang diterima agar notifikasi tidak bisa dipakai mengalihkan ke situs lain.
     */
    private function safeUrl(?string $url): ?string
    {
        return $url !== null && str_starts_with($url, '/') && ! str_starts_with($url, '//') ? $url : null;
    }
}
