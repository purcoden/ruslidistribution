<?php

namespace App\Modules\Campaigns\Support;

use Illuminate\Support\Str;

/**
 * Isi email blast sebagai daftar blok. Hanya jenis blok dan kolom yang dikenal yang disimpan,
 * dan hasil render selalu berupa HTML berlapis gaya inline yang aman untuk klien email.
 */
final class EmailBlocks
{
    public const TYPES = [
        'heading' => 'Judul', 'text' => 'Teks', 'button' => 'Tombol', 'image' => 'Gambar',
        'table' => 'Tabel', 'callout' => 'Sorotan', 'divider' => 'Garis pemisah', 'signature' => 'Tanda tangan sales',
    ];

    public const MAX_BLOCKS = 30;

    public function __construct(private readonly Personalizer $personalizer) {}

    /**
     * Template bawaan; bisa dipakai sebagai titik awal lalu diubah.
     *
     * @return array<string, array{name: string, preheader: string, blocks: list<array<string, string>>}>
     */
    public static function presets(): array
    {
        return [
            'tarif' => [
                'name' => 'Penawaran tarif', 'preheader' => 'Tarif terbaru untuk rute yang sering Anda kirim.',
                'blocks' => [
                    ['type' => 'heading', 'title' => 'Tarif freight terbaru', 'text' => 'Penawaran khusus untuk {{perusahaan}}.'],
                    ['type' => 'text', 'text' => "Yth. {{nama}},\n\nKami menyampaikan tarif terbaru yang berlaku bulan ini."],
                    ['type' => 'table', 'title' => 'Rute pilihan', 'text' => "Jakarta - Surabaya | 20ft | mulai Rp 0\nJakarta - Singapura | 40ft | mulai USD 0"],
                    ['type' => 'button', 'label' => 'Minta penawaran', 'url' => 'https://example.com'],
                ],
            ],
            'pengumuman' => [
                'name' => 'Pengumuman layanan', 'preheader' => 'Ada perubahan layanan yang perlu Anda ketahui.',
                'blocks' => [
                    ['type' => 'heading', 'title' => 'Pengumuman layanan', 'text' => ''],
                    ['type' => 'text', 'text' => "Yth. {{nama}},\n\nTulis pengumuman Anda di sini."],
                    ['type' => 'callout', 'text' => 'Berlaku mulai tanggal …'],
                ],
            ],
            'sapaan' => [
                'name' => 'Sapaan & perkenalan', 'preheader' => 'Perkenalan singkat dari tim kami.',
                'blocks' => [
                    ['type' => 'text', 'text' => "Yth. {{nama}},\n\nPerkenalkan, kami dari {{company}}. Kami siap membantu kebutuhan pengiriman {{perusahaan}}."],
                    ['type' => 'button', 'label' => 'Balas email ini', 'url' => 'https://example.com'],
                ],
            ],
        ];
    }

    /**
     * Bersihkan masukan formulir: buang jenis tak dikenal, pangkas panjang, kosongkan URL non-https.
     *
     * @param  array<int|string, mixed>  $raw
     * @return list<array<string, string>>
     */
    public static function normalize(array $raw): array
    {
        $blocks = [];

        foreach (array_values($raw) as $b) {
            if (! is_array($b) || ! isset(self::TYPES[$b['type'] ?? ''])) {
                continue;
            }

            $text = fn (string $k, int $max) => Str::limit(trim((string) ($b[$k] ?? '')), $max, '');
            $url = fn (string $k) => self::safeUrl(trim((string) ($b[$k] ?? ''))) ?? '';

            $blocks[] = array_filter(match ($b['type']) {
                'heading' => ['type' => 'heading', 'title' => $text('title', 160), 'text' => $text('text', 300)],
                'text' => ['type' => 'text', 'text' => $text('text', 5000)],
                'callout' => ['type' => 'callout', 'text' => $text('text', 1000)],
                'button' => ['type' => 'button', 'label' => $text('label', 60), 'url' => $url('url')],
                'image' => ['type' => 'image', 'url' => $url('url'), 'alt' => $text('alt', 160), 'link' => $url('link')],
                'table' => ['type' => 'table', 'title' => $text('title', 120), 'text' => $text('text', 3000)],
                'divider' => ['type' => 'divider'],
                'signature' => ['type' => 'signature'],
            }, fn ($v, $k) => $k === 'type' || $v !== '', ARRAY_FILTER_USE_BOTH);

            if (count($blocks) >= self::MAX_BLOCKS) {
                break;
            }
        }

        return $blocks;
    }

    public static function safeUrl(string $url): ?string
    {
        return preg_match('#^https://[^\s<>"\']+$#i', $url) === 1 && mb_strlen($url) <= 1000 ? $url : null;
    }

    /**
     * @param  list<array<string, string>>  $blocks
     * @param  array<string, string>  $values  variabel personalisasi
     * @param  ?\Closure(string): string  $link  pembungkus tautan (pelacak klik); null = tautan asli
     */
    public function render(array $blocks, array $values, ?\Closure $link = null): string
    {
        $link ??= fn (string $u) => $u;
        $p = fn (?string $t) => $this->personalizer->apply((string) $t, $values);
        $out = '';

        foreach ($blocks as $b) {
            $out .= match ($b['type'] ?? '') {
                'heading' => '<h1 style="margin:0 0 8px;font-size:24px;line-height:1.25;color:#0a3b1e;">'.e($p($b['title'] ?? '')).'</h1>'
                    .(filled($b['text'] ?? null) ? '<p style="margin:0 0 16px;font-size:16px;color:#475467;">'.e($p($b['text'])).'</p>' : '<div style="height:8px;"></div>'),
                'text' => '<div style="margin:0 0 16px;font-size:15px;line-height:1.6;">'.$this->markdown($p($b['text'] ?? ''), $link).'</div>',
                'callout' => '<div style="margin:0 0 16px;padding:14px 16px;background:#fef9c3;border-left:4px solid #eab308;border-radius:4px;font-size:15px;line-height:1.5;">'.e($p($b['text'] ?? '')).'</div>',
                'button' => $this->button($b, $p, $link),
                'image' => $this->image($b, $p, $link),
                'table' => $this->table($b, $p),
                'signature' => $this->signature($values),
                'divider' => '<hr style="border:0;border-top:1px solid #e4e7ec;margin:20px 0;">',
                default => '',
            };
        }

        return $out;
    }

    /** Tanda tangan otomatis dari data sales pemilik campaign: nama, telepon, dan tombol WhatsApp. */
    private function signature(array $values): string
    {
        $phone = trim((string) ($values['telepon'] ?? ''));
        $wa = preg_replace('/\D+/', '', (string) ($values['wa'] ?? ''));

        return '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:8px 0 16px;border-top:1px solid #e4e7ec;padding-top:12px;width:100%;"><tr><td style="padding-top:12px;font-size:14px;line-height:1.5;">'
            .'<strong>'.e($values['sales'] ?? '').'</strong><br><span style="color:#475467;">Sales Executive, '.e($values['company'] ?? '').'</span>'
            .($phone !== '' ? '<br><span style="color:#475467;">'.e($phone).'</span>' : '')
            .($wa !== '' ? '<br><a href="https://wa.me/'.e($wa).'" style="display:inline-block;margin-top:8px;color:#087a30;font-weight:bold;text-decoration:none;">Balas via WhatsApp →</a>' : '')
            .'</td></tr></table>';
    }

    private function markdown(string $text, \Closure $link): string
    {
        $html = $this->personalizer->html($text);

        return preg_replace_callback('/href="(https?:\/\/[^"]+)"/i', fn ($m) => 'href="'.e($link(html_entity_decode($m[1]))).'"', $html);
    }

    /** @param \Closure(?string): string $p */
    private function button(array $b, \Closure $p, \Closure $link): string
    {
        if (blank($b['url'] ?? null) || blank($b['label'] ?? null)) {
            return '';
        }

        return '<p style="margin:0 0 16px;"><a href="'.e($link($b['url'])).'" style="display:inline-block;background:#087a30;color:#ffffff;text-decoration:none;font-weight:bold;font-size:15px;padding:12px 22px;border-radius:6px;">'.e($p($b['label'])).'</a></p>';
    }

    private function image(array $b, \Closure $p, \Closure $link): string
    {
        if (blank($b['url'] ?? null)) {
            return '';
        }

        $img = '<img src="'.e($b['url']).'" alt="'.e($p($b['alt'] ?? '')).'" width="552" style="display:block;width:100%;max-width:100%;height:auto;border:0;border-radius:6px;">';

        return '<div style="margin:0 0 16px;">'.(filled($b['link'] ?? null) ? '<a href="'.e($link($b['link'])).'">'.$img.'</a>' : $img).'</div>';
    }

    private function table(array $b, \Closure $p): string
    {
        $rows = array_filter(array_map('trim', preg_split('/\R/', $p($b['text'] ?? '')) ?: []), 'strlen');
        if (! $rows) {
            return '';
        }

        $html = '<div style="margin:0 0 16px;">'.(filled($b['title'] ?? null) ? '<div style="margin-bottom:6px;font-weight:bold;">'.e($p($b['title'])).'</div>' : '')
            .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e4e7ec;border-radius:6px;font-size:14px;">';

        foreach ($rows as $i => $row) {
            $html .= '<tr'.($i % 2 ? ' style="background:#f9fafb;"' : '').'>';
            foreach (array_map('trim', explode('|', $row)) as $cell) {
                $html .= '<td style="padding:9px 12px;border-bottom:1px solid #e4e7ec;">'.e($cell).'</td>';
            }
            $html .= '</tr>';
        }

        return $html.'</table></div>';
    }
}
