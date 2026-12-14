<?php

namespace App\Support\Export;

use App\Models\User;
use App\Modules\Organization\Models\Company;
use App\Support\CompanyContext;

/**
 * Data kop laporan perusahaan aktif. PDF memakai logo; Excel hanya teks kop.
 */
final class ExportKop
{
    public function __construct(
        public readonly string $name,
        public readonly string $group,
        public readonly ?string $logoDataUri,
        public readonly string $printedBy,
        public readonly string $printedAt,
        /** @var list<string> logo tambahan (kop grup memuat logo semua perusahaan) */
        public readonly array $logos = [],
    ) {}

    /**
     * Kop gabungan beberapa perusahaan: nama grup dan logo setiap perusahaan.
     *
     * @param  iterable<Company>  $companies
     */
    public static function group(iterable $companies, ?User $user = null): self
    {
        $logos = [];
        $names = [];

        foreach ($companies as $company) {
            $names[] = $company->name;
            $path = $company->logo_path ? public_path($company->logo_path) : null;
            $path && is_file($path) && $logos[] = 'data:image/png;base64,'.base64_encode((string) file_get_contents($path));
        }

        return new self('Bina Group', implode(' · ', $names), $logos[0] ?? null, ($user ?? auth()->user())?->name ?? 'Sistem', now()->setTimezone(config('app.timezone'))->format('d/m/Y H:i'), $logos);
    }

    public static function current(?User $user = null): self
    {
        $company = app(CompanyContext::class)->current();
        $path = $company->logo_path ? public_path($company->logo_path) : null;
        $logo = $path && is_file($path) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($path)) : null;

        return new self(
            $company->legal_name ?: $company->name,
            'Bina Group',
            $logo,
            ($user ?? auth()->user())?->name ?? 'Sistem',
            now()->setTimezone(config('app.timezone'))->format('d/m/Y H:i'),
        );
    }
}
