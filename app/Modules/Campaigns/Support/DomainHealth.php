<?php

namespace App\Modules\Campaigns\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Kesehatan domain pengirim email: SPF, DKIM (bila selector diketahui), DMARC, dan MX lewat DNS.
 * Hasil di-cache sejam; bila DNS tidak bisa dijangkau statusnya "unknown", bukan gagal.
 */
final class DomainHealth
{
    /** @param ?\Closure(string, string): (list<string>|null) $resolver (nama, jenis TXT|MX) => daftar nilai, null bila gagal */
    public function __construct(private readonly ?\Closure $resolver = null) {}

    public static function senderDomain(): ?string
    {
        $address = (string) config('mail.from.address');

        return str_contains($address, '@') ? mb_strtolower(substr(strrchr($address, '@'), 1)) : null;
    }

    /**
     * @return list<array{label: string, status: 'ok'|'warn'|'unknown', detail: string}>
     */
    public function check(?string $domain = null): array
    {
        $domain ??= self::senderDomain();

        if ($domain === null || in_array($domain, ['example.com', 'localhost'], true)) {
            return [['label' => 'Domain pengirim', 'status' => 'warn', 'detail' => 'MAIL_FROM_ADDRESS belum diisi dengan domain asli.']];
        }

        return Cache::remember('domain-health:'.$domain, 3600, fn () => $this->run($domain));
    }

    /** @return list<array{label: string, status: string, detail: string}> */
    private function run(string $domain): array
    {
        $txt = $this->lookup($domain, 'TXT');
        $dmarc = $this->lookup('_dmarc.'.$domain, 'TXT');
        $mx = $this->lookup($domain, 'MX');
        $selector = config('crm.campaign.dkim_selector');
        $dkim = $selector ? $this->lookup($selector.'._domainkey.'.$domain, 'TXT') : null;

        $spf = $txt === null ? null : collect($txt)->first(fn ($t) => str_starts_with(mb_strtolower($t), 'v=spf1'));
        $policy = $dmarc === null ? null : collect($dmarc)->first(fn ($t) => str_starts_with(mb_strtolower($t), 'v=dmarc1'));

        return [
            ['label' => 'Domain', 'status' => 'ok', 'detail' => $domain],
            $this->row('SPF', $txt, $spf, 'Rekaman SPF ditemukan.', 'Tidak ada rekaman SPF: email mudah masuk spam.'),
            $selector
                ? $this->row('DKIM', $dkim, $dkim ? ($dkim[0] ?? null) : null, 'Kunci DKIM ('.$selector.') ditemukan.', 'Kunci DKIM untuk selector '.$selector.' tidak ditemukan.')
                : ['label' => 'DKIM', 'status' => 'unknown', 'detail' => 'Selector DKIM belum diatur (CRM_DKIM_SELECTOR), tidak bisa diperiksa.'],
            $this->row('DMARC', $dmarc, $policy, $policy ? 'Kebijakan: '.(preg_match('/p=(\w+)/i', $policy, $m) ? $m[1] : 'tidak terbaca').'.' : '', 'Tidak ada rekaman DMARC.'),
            $this->row('MX', $mx, $mx ? ($mx[0] ?? null) : null, 'Domain bisa menerima balasan.', 'Domain tidak punya MX: balasan pelanggan tidak sampai.'),
        ];
    }

    /** @param ?list<string> $records */
    private function row(string $label, ?array $records, ?string $found, string $ok, string $warn): array
    {
        if ($records === null) {
            return ['label' => $label, 'status' => 'unknown', 'detail' => 'DNS tidak bisa dijangkau dari server ini.'];
        }

        return $found ? ['label' => $label, 'status' => 'ok', 'detail' => $ok] : ['label' => $label, 'status' => 'warn', 'detail' => $warn];
    }

    /** @return ?list<string> */
    private function lookup(string $name, string $type): ?array
    {
        if ($this->resolver) {
            return ($this->resolver)($name, $type);
        }

        $records = @dns_get_record($name, $type === 'MX' ? DNS_MX : DNS_TXT);

        if ($records === false) {
            return null;
        }

        return array_values(array_map(fn ($r) => $type === 'MX' ? (string) ($r['target'] ?? '') : (string) ($r['txt'] ?? ''), $records));
    }
}
