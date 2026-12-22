<?php

namespace App\Modules\Labels\Support;

final class LabelText
{
    /**
     * Breaks the name into the lines that fit, measured with the PDF font. Too long: a smaller size, then "…".
     *
     * @return array{name_lines: list<string>, name_size: float}
     */
    public static function fit(string $name, float $width, float $size, int $maxLines): array
    {
        $metrics = app('dompdf')->getFontMetrics();
        $font = $metrics->getFont('DejaVu Sans', 'bold');
        $fits = fn (string $text, float $at) => $metrics->getTextWidth($text, $font, $at) <= $width;
        // A lone dash stays with the word before it, so no line starts with "— 600g".
        $words = preg_split('/\s+(?![—–\-·|](?:\s|$))/u', trim($name)) ?: [''];
        $smallest = max(5.0, round($size * 0.8, 1));

        for ($at = $size; ; $at = max($smallest, $at - 0.5)) {
            $lines = [];
            foreach ($words as $word) {
                $last = array_key_last($lines);
                if ($last !== null && $fits($lines[$last].' '.$word, $at)) {
                    $lines[$last] .= ' '.$word;
                } else {
                    $lines[] = $word;
                }
            }

            if (count($lines) <= $maxLines || $at <= $smallest) {
                break;
            }
        }

        if (count($lines) > $maxLines) {
            $kept = array_slice($lines, 0, $maxLines);
            $tail = implode(' ', array_slice($lines, $maxLines - 1));
            while (mb_strlen($tail) > 1 && ! $fits($tail.'…', $at)) {
                $tail = rtrim(mb_substr($tail, 0, -1), ' —-·,');
            }
            $kept[$maxLines - 1] = $tail.'…';
            $lines = $kept;
        }

        return ['name_lines' => $lines, 'name_size' => $at];
    }
}
