<?php

namespace App\Support;

use App\Models\User;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Visits\Models\Visit;
use App\Support\Enums\Role;
use Carbon\CarbonImmutable;

/**
 * Data kerangka halaman (menu samping, tab bawah mobile, kartu pengguna) untuk pengguna dan perusahaan aktif.
 */
final class ShellData
{
    /** @var array{key: string, data: array<string, mixed>}|null */
    private ?array $cache = null;

    public function __construct(private readonly Access $access, private readonly NavBadges $badges) {}

    /**
     * @return array<string, mixed>
     */
    public function for(User $user): array
    {
        // Kunci pengguna + perusahaan: konteks bisa berganti di antara dua render dalam proses yang sama (tes, Octane).
        $key = $user->getKey().':'.app(CompanyContext::class)->id();

        if ($this->cache === null || $this->cache['key'] !== $key) {
            $this->cache = ['key' => $key, 'data' => $this->build($user)];
        }

        return $this->cache['data'];
    }

    /**
     * @return array<string, mixed>
     */
    private function build(User $user): array
    {
        $level = $this->access->levelFor($user);
        $membership = $this->access->membership($user);
        $roleName = $user->getRoleNames()->map(fn ($r) => Role::labelFor($r))->first();

        return [
            'navBadges' => $this->badges->for($user),
            'scopeText' => match ($level) {
                AccessLevel::All => 'Dapat melihat dan mengelola semua cabang',
                AccessLevel::Branch => 'Dapat melihat semua cabang',
                AccessLevel::Own => 'Hanya data milik Anda',
            },
            'branchName' => $membership?->branch?->name ?? 'Semua cabang',
            'roleName' => $roleName ?? 'Tanpa role',
            'initials' => collect(preg_split('/\s+/', trim($user->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode(''),
            'checkInUrl' => $this->checkInUrl($user),
        ];
    }

    /**
     * Tombol tengah tab bawah: langsung ke check-in bila ada kunjungan yang siap hari ini, selain itu ke daftar kunjungan.
     */
    private function checkInUrl(User $user): string
    {
        if (! $user->can('visits.view')) {
            return route('dashboard');
        }

        $ready = Visit::query()->where('user_id', $user->getKey())->where('approval', 'approved')->where('status', 'planned')
            ->whereBetween('scheduled_at', [CarbonImmutable::now()->startOfDay(), CarbonImmutable::now()->endOfDay()])->orderBy('scheduled_at')->first();

        return $ready && $user->can('visits.update') ? route('visits.check-in', $ready) : route('visits.index', ['tab' => 'today']);
    }
}
