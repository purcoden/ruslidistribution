<?php

namespace App\Modules\Recruitment\Actions;

use App\Models\User;
use App\Modules\Recruitment\Models\JobPosting;
use App\Modules\Recruitment\Support\CvTextExtractor;
use App\Modules\Recruitment\Support\RecruitmentRuleException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pelamar dari luar halaman karier (mis. Jobstreet): banyak CV sekaligus atau CSV (nama, email, telepon).
 * Email dan nomor HP dibaca dari isi CV untuk mendeteksi duplikat. Pertanyaan penyaring belum dijawab,
 * jadi hanya skor kata kunci yang dihitung dan tidak ada yang dianggap gagal penyaring.
 */
final class ImportApplicants
{
    public const MAX_FILES = 20;

    public const MAX_ROWS = 500;

    public function __construct(private readonly ApplyToJob $apply, private readonly CvTextExtractor $extractor) {}

    /**
     * @param  list<UploadedFile>  $files
     * @return array{created: int, duplicates: int, failed: list<string>}
     */
    public function cvs(JobPosting $job, array $files, string $source, User $by): array
    {
        $out = ['created' => 0, 'duplicates' => 0, 'failed' => []];

        foreach (array_slice($files, 0, self::MAX_FILES) as $file) {
            $name = $file->getClientOriginalName();
            $ext = mb_strtolower($file->getClientOriginalExtension());

            if (! in_array($ext, CvTextExtractor::EXTENSIONS, true) || $file->getSize() > 5 * 1024 * 1024) {
                $out['failed'][] = $name.' (format harus PDF/DOC/DOCX, maksimal 5 MB)';

                continue;
            }

            $text = (string) $this->extractor->extract($file->getRealPath(), $ext);
            preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text, $email);
            preg_match('/(?:\+62|62|0)8[\d\s\-]{8,13}\d/', $text, $phone);

            try {
                $this->apply->handle($job, ['name' => $this->nameFrom($name), 'email' => $email[0] ?? null, 'phone' => $phone[0] ?? null], $file, $source, $by->getKey(), true);
                $out['created']++;
            } catch (RecruitmentRuleException) {
                $out['duplicates']++;
            } catch (Throwable $e) {
                report($e);
                $out['failed'][] = $name.' (gagal diproses)';
            }
        }

        return $out;
    }

    /** @return array{created: int, duplicates: int, failed: list<string>} */
    public function csv(JobPosting $job, UploadedFile $file, string $source, User $by): array
    {
        $out = ['created' => 0, 'duplicates' => 0, 'failed' => []];
        $handle = fopen($file->getRealPath(), 'r');

        if ($handle === false) {
            return array_merge($out, ['failed' => ['File CSV tidak bisa dibaca.']]);
        }

        $first = fgets($handle);
        $delimiter = substr_count((string) $first, ';') > substr_count((string) $first, ',') ? ';' : ',';
        rewind($handle);

        $header = array_map(fn ($h) => Str::lower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), (array) fgetcsv($handle, 0, $delimiter));
        $col = fn (array $names) => collect($names)->map(fn ($n) => array_search($n, $header, true))->first(fn ($i) => $i !== false);
        [$iName, $iEmail, $iPhone] = [$col(['nama', 'name']), $col(['email', 'e-mail']), $col(['telepon', 'phone', 'hp', 'no hp', 'whatsapp'])];

        if ($iName === null) {
            fclose($handle);

            return array_merge($out, ['failed' => ['Kolom "nama" tidak ditemukan di baris pertama CSV.']]);
        }

        $line = 1;
        while (($row = fgetcsv($handle, 0, $delimiter)) !== false && $line <= self::MAX_ROWS) {
            $line++;
            $name = trim((string) ($row[$iName] ?? ''));

            if ($name === '') {
                continue;
            }

            $email = $iEmail !== null ? trim((string) ($row[$iEmail] ?? '')) : null;

            if ($email !== null && $email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $out['failed'][] = "Baris $line ($name): email tidak valid";

                continue;
            }

            try {
                $this->apply->handle($job, ['name' => $name, 'email' => $email ?: null, 'phone' => $iPhone !== null ? ($row[$iPhone] ?? null) : null], null, $source, $by->getKey(), true);
                $out['created']++;
            } catch (RecruitmentRuleException) {
                $out['duplicates']++;
            } catch (Throwable $e) {
                report($e);
                $out['failed'][] = "Baris $line ($name): gagal diproses";
            }
        }

        fclose($handle);

        return $out;
    }

    private function nameFrom(string $filename): string
    {
        $base = pathinfo($filename, PATHINFO_FILENAME);
        $base = preg_replace('/\b(cv|resume|curriculum|vitae|lamaran|terbaru|update|final)\b/i', ' ', str_replace(['_', '-', '.'], ' ', $base));
        $base = trim((string) preg_replace('/\s+/', ' ', preg_replace('/\d+/', ' ', (string) $base)));

        return $base === '' ? 'Kandidat tanpa nama' : Str::title(Str::limit($base, 80, ''));
    }
}
