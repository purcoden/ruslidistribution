<?php

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Models\JobPosting;
use Illuminate\Support\Str;

/**
 * Penyaringan dan skor berbasis aturan (tanpa AI, tidak ada data yang keluar dari server).
 *
 * - Pertanyaan penyaring dengan syarat wajib (knockout): lolos atau tidak, lengkap dengan alasannya.
 * - Skor 0-100 dari kecocokan kata kunci syarat wajib (bobot 60), nilai tambah (25), dan jawaban penyaring (15).
 *   Komponen yang tidak ada dibuang dan bobotnya dibagi ulang.
 * Hasilnya saran untuk HRD: tidak ada keputusan menolak yang diambil di sini.
 */
final class ScreeningEvaluator
{
    private const W_MUST = 60;

    private const W_NICE = 25;

    private const W_ANSWERS = 15;

    /**
     * @param  array<string, mixed>  $answers
     * @return array{knockout_failed: bool, reasons: list<string>, score: ?int, breakdown: array<string, mixed>}
     */
    public function evaluate(JobPosting $job, array $answers, ?string $cvText, bool $imported = false): array
    {
        if ($job->screening_mode === 'off') {
            return ['knockout_failed' => false, 'reasons' => [], 'score' => null, 'breakdown' => ['mode' => 'off']];
        }

        [$reasons, $ok, $total] = $this->knockout((array) $job->questions, $answers, $imported);

        $haystack = $this->normalize(($cvText ?? '').' '.$this->textAnswers((array) $job->questions, $answers));
        $readable = trim($haystack) !== '';

        $must = $this->keywords((array) $job->must_have, $haystack, $readable);
        $nice = $this->keywords((array) $job->nice_to_have, $haystack, $readable);

        $parts = [];
        $must['ratio'] !== null && $parts[] = [self::W_MUST, $must['ratio']];
        $nice['ratio'] !== null && $parts[] = [self::W_NICE, $nice['ratio']];
        ! $imported && $total > 0 && $parts[] = [self::W_ANSWERS, $ok / $total];

        $weights = array_sum(array_column($parts, 0));
        $score = $weights > 0 ? (int) round(100 * array_sum(array_map(fn ($p) => $p[0] * $p[1], $parts)) / $weights) : null;

        return [
            'knockout_failed' => $reasons !== [],
            'reasons' => $reasons,
            'score' => $score,
            'breakdown' => [
                'must' => ['matched' => $must['matched'], 'missing' => $must['missing']],
                'nice' => ['matched' => $nice['matched'], 'missing' => $nice['missing']],
                'answers' => ['ok' => $ok, 'total' => $total],
                'cv_unreadable' => ! $readable && ((array) $job->must_have !== [] || (array) $job->nice_to_have !== []),
                'imported' => $imported,
            ],
        ];
    }

    /** @return array{0: list<string>, 1: int, 2: int} alasan gagal, jumlah syarat terpenuhi, jumlah syarat */
    private function knockout(array $questions, array $answers, bool $imported): array
    {
        $reasons = [];
        $ok = 0;
        $total = 0;

        foreach ($questions as $q) {
            $rule = $q['knockout'] ?? null;

            if (! is_array($rule) || $rule === []) {
                continue;
            }

            $answer = $answers[$q['key']] ?? null;

            if ($answer === null || $answer === '') {
                continue;       // belum dijawab (mis. hasil import): tidak dihitung gagal
            }

            $total++;
            $label = (string) ($q['label'] ?? 'Pertanyaan');
            $type = $q['type'] ?? 'text';

            if ($type === 'yes_no' && isset($rule['answer'])) {
                $pass = $answer === $rule['answer'];
                $pass || $reasons[] = sprintf('%s: dijawab %s, dibutuhkan %s', $label, $answer === 'yes' ? 'Ya' : 'Tidak', $rule['answer'] === 'yes' ? 'Ya' : 'Tidak');
            } elseif ($type === 'number') {
                $n = (float) str_replace(',', '.', (string) $answer);
                $pass = ! (isset($rule['min']) && $n < (float) $rule['min']) && ! (isset($rule['max']) && $n > (float) $rule['max']);
                $pass || $reasons[] = sprintf('%s: %s (syarat %s)', $label, $answer, $this->range($rule));
            } elseif ($type === 'choice' && ! empty($rule['accept'])) {
                $pass = in_array($answer, (array) $rule['accept'], true);
                $pass || $reasons[] = sprintf('%s: "%s" (diterima: %s)', $label, $answer, implode(', ', (array) $rule['accept']));
            } else {
                $pass = true;
            }

            $pass && $ok++;
        }

        return [$reasons, $ok, $total];
    }

    private function range(array $rule): string
    {
        return match (true) {
            isset($rule['min'], $rule['max']) => $rule['min'].' sampai '.$rule['max'],
            isset($rule['min']) => 'minimal '.$rule['min'],
            default => 'maksimal '.($rule['max'] ?? '-'),
        };
    }

    private function textAnswers(array $questions, array $answers): string
    {
        $out = [];

        foreach ($questions as $q) {
            if (($q['type'] ?? '') === 'text' && filled($answers[$q['key']] ?? null)) {
                $out[] = (string) $answers[$q['key']];
            }
        }

        return implode(' ', $out);
    }

    /**
     * Kata kunci boleh punya alternatif dipisah "|" (mis. "excel|spreadsheet"); cocok bila salah satu ada.
     *
     * @param  list<string>  $keywords
     * @return array{ratio: ?float, matched: list<string>, missing: list<string>}
     */
    private function keywords(array $keywords, string $haystack, bool $readable): array
    {
        $keywords = array_values(array_filter(array_map('trim', $keywords), fn ($k) => $k !== ''));

        if ($keywords === [] || ! $readable) {
            return ['ratio' => null, 'matched' => [], 'missing' => $readable ? [] : $keywords];
        }

        $matched = [];
        $missing = [];

        foreach ($keywords as $keyword) {
            $found = false;

            foreach (explode('|', $keyword) as $alt) {
                $alt = $this->normalize($alt);

                if ($alt !== '' && preg_match('/(?<![a-z0-9])'.preg_quote($alt, '/').'(?![a-z0-9])/u', $haystack)) {
                    $found = true;
                    break;
                }
            }

            $found ? $matched[] = $keyword : $missing[] = $keyword;
        }

        return ['ratio' => count($matched) / count($keywords), 'matched' => $matched, 'missing' => $missing];
    }

    private function normalize(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', Str::lower(Str::ascii($text))));
    }
}
