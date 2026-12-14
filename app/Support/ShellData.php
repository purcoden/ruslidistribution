<?php

namespace App\Support;

use App\Models\User;

/**
 * Page shell data (user card in the sidebar and top bar) for the current user and company.
 */
final class ShellData
{
    /** @var array{key: string, data: array<string, mixed>}|null */
    private ?array $cache = null;

    /**
     * @return array<string, mixed>
     */
    public function for(User $user): array
    {
        // Keyed by user + company: the context can change between two renders in the same process (tests, Octane).
        $key = $user->getKey().':'.app(CompanyContext::class)->id();

        if ($this->cache === null || $this->cache['key'] !== $key) {
            $this->cache = ['key' => $key, 'data' => [
                'roleName' => $user->getRoleNames()->map(fn (string $r) => RoleCatalog::label($r))->first() ?? 'No role',
                'unreadNotifications' => $user->unreadNotifications()->count(),
                'initials' => collect(preg_split('/\s+/', trim($user->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode(''),
            ]];
        }

        return $this->cache['data'];
    }
}
