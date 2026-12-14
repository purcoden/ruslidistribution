<?php

namespace App\Modules\Documents\Support;

use App\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Modules\Documents\Models\Document;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Menyimpan berkas customer dengan pemeriksaan ketat: ekstensi daftar putih, isi (MIME dan penanda
 * berkas) harus cocok dengan ekstensi, nama di disk acak, dan disimpan di disk privat.
 */
final class DocumentStore
{
    public const MAX_KB = 10240;

    /** ekstensi => MIME yang boleh terdeteksi dari isi berkas */
    private const TYPES = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
    ];

    /**
     * @throws InvalidArgumentException pesan aman ditampilkan ke pengguna
     */
    public function store(UploadedFile $file, Customer $customer, User $uploader, string $category, ?string $title, ?CarbonInterface $expiresOn): Document
    {
        if (! $file->isValid() || $file->getSize() === false || $file->getSize() > self::MAX_KB * 1024) {
            throw new InvalidArgumentException('Berkas tidak valid atau lebih dari '.(self::MAX_KB / 1024).' MB.');
        }

        $extension = mb_strtolower($file->getClientOriginalExtension());
        $allowed = self::TYPES[$extension] ?? null;

        if ($allowed === null) {
            throw new InvalidArgumentException('Jenis berkas tidak diizinkan. Gunakan PDF, JPG, PNG, DOCX, atau XLSX.');
        }

        $path = $file->getRealPath();
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);

        if (! in_array($mime, $allowed, true) || ! $this->signatureMatches($extension, $path)) {
            throw new InvalidArgumentException('Isi berkas tidak sesuai dengan ekstensinya.');
        }

        $stored = sprintf('documents/%d/%d/%s.%s', $customer->company_id, $customer->getKey(), Str::uuid(), $extension);
        Storage::disk('local')->put($stored, file_get_contents($path));

        $document = new Document([
            'customer_id' => $customer->getKey(),
            'uploaded_by' => $uploader->getKey(),
            'category' => $category,
            'title' => Str::limit(trim((string) $title) !== '' ? trim($title) : pathinfo($this->displayName($file), PATHINFO_FILENAME), 190, ''),
            'original_name' => $this->displayName($file),
            'path' => $stored,
            'mime' => $mime === 'application/zip' || $mime === 'application/octet-stream' ? $this->mimeFor($extension) : $mime,
            'size' => (int) $file->getSize(),
            'sha256' => hash_file('sha256', $path),
            'expires_on' => $expiresOn?->toDateString(),
        ]);

        try {
            $document->save();
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($stored);

            throw $e;
        }

        return $document;
    }

    public function mimeFor(string $extension): string
    {
        return match ($extension) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            default => 'application/octet-stream',
        };
    }

    private function signatureMatches(string $extension, string $path): bool
    {
        $head = (string) file_get_contents($path, false, null, 0, 8);

        return match ($extension) {
            'pdf' => str_starts_with($head, '%PDF-'),
            'jpg', 'jpeg' => str_starts_with($head, "\xFF\xD8\xFF"),
            'png' => str_starts_with($head, "\x89PNG\r\n\x1a\n"),
            'docx', 'xlsx' => str_starts_with($head, 'PK'),
            default => false,
        };
    }

    /**
     * Nama untuk tampilan dan unduhan: tanpa path, karakter kontrol, atau pemisah direktori.
     */
    private function displayName(UploadedFile $file): string
    {
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $name = preg_replace('/[\x00-\x1F\x7F"<>|:*?\\\\\/]+/u', '_', $name) ?? 'berkas';

        return Str::limit($name !== '' ? $name : 'berkas', 150, '');
    }
}
