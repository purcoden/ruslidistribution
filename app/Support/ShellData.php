<?php

namespace App\Support;

use App\Models\User;

/**
 * Data kerangka halaman (kartu pengguna di sidebar dan bar atas) untuk pengguna dan perusahaan aktif.
 */
final class ShellData
{
    /** @var array{key: string, data: array<string, string>}|null */
    private ?array $cache = null;

    /**
     * @return array<string, string>
     */
    public function for(User $user): array
    {
        // Kunci pengguna + perusahaan: konteks bisa berganti di antara dua render dalam proses yang sama (tes, Octane).
        $key = $user->getKey().':'.app(CompanyContext::class)->id();

        if ($this->cache === null || $this->cache['key'] !== $key) {
            $this->cache = ['key' => $key, 'data' => [
                'roleName' => $user->getRoleNames()->map(fn (string $r) => RoleCatalog::label($r))->first() ?? 'Tanpa role',
                'initials' => collect(preg_split('/\s+/', trim($user->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode(''),
            ]];
        }

        return $this->cache['data'];
    }
}
