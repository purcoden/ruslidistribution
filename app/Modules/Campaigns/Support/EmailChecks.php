<?php

namespace App\Modules\Campaigns\Support;

use App\Modules\Campaigns\Models\Campaign;

/**
 * "Pemeriksaan sebelum kirim": daftar hal yang perlu dilihat penulis sebelum menjadwalkan.
 */
final class EmailChecks
{
    /**
     * @return list<array{ok: bool, text: string}>
     */
    public static function for(Campaign $campaign, ?int $audience): array
    {
        $subjects = array_values(array_filter($campaign->subject_variants ?? [], 'filled'));
        $blocks = $campaign->blocks ?? [];
        $all = implode("\n", [$campaign->body, $campaign->preheader, ...$subjects, ...array_map(fn ($b) => implode(' ', array_filter($b, 'is_string')), $blocks)]);

        preg_match_all('/\{\{\s*([^}]*?)\s*\}\}/', $all, $m);
        $unknown = array_values(array_unique(array_filter($m[1], fn ($t) => ! isset(Personalizer::TOKENS['{{'.$t.'}}']))));

        $placeholders = preg_match('/\[[A-Z][A-Z ]{2,}\]|example\.com/', $all) === 1;
        $maxSubject = $subjects ? max(array_map('mb_strlen', $subjects)) : 0;

        return [
            ['ok' => $subjects !== [], 'text' => $subjects ? count($subjects).' variasi subjek terisi' : 'Subjek belum diisi'],
            ['ok' => $maxSubject <= 70, 'text' => $maxSubject <= 70 ? 'Subjek tidak terlalu panjang' : 'Subjek lebih dari 70 karakter, bisa terpotong di kotak masuk'],
            ['ok' => filled($campaign->preheader), 'text' => filled($campaign->preheader) ? 'Teks pratinjau terisi' : 'Teks pratinjau kosong, klien email akan menampilkan awal isi'],
            ['ok' => $unknown === [], 'text' => $unknown === [] ? 'Semua variabel dikenal' : 'Variabel tidak dikenal: {{'.implode('}}, {{', $unknown).'}}'],
            ['ok' => ! $placeholders, 'text' => $placeholders ? 'Masih ada teks contoh (example.com atau [TEKS]) yang belum diganti' : 'Tidak ada teks contoh yang tertinggal'],
            ['ok' => $campaign->hasEmailContent(), 'text' => $campaign->hasEmailContent() ? 'Isi email terisi' : 'Isi email kosong'],
            ['ok' => $audience === null || $audience > 0, 'text' => $audience === null ? 'Tautan berhenti berlangganan otomatis ada di setiap email' : ($audience > 0 ? $audience.' penerima aktif, yang berhenti berlangganan sudah dikecualikan' : 'Audiens kosong')],
        ];
    }
}
