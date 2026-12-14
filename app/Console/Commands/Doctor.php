<?php

namespace App\Console\Commands;

use App\Modules\Organization\Models\Company;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

#[Signature('crm:doctor')]
#[Description('Periksa kesiapan produksi: konfigurasi keamanan, database, antrean, email, penyimpanan')]
class Doctor extends Command
{
    public function handle(): int
    {
        $production = app()->isProduction();
        $checks = [
            ['APP_ENV production', $production, 'warn', 'Set APP_ENV=production di server produksi.'],
            ['APP_DEBUG mati', ! config('app.debug'), $production ? 'fail' : 'warn', 'Set APP_DEBUG=false; debug membocorkan data dan kunci.'],
            ['APP_KEY terisi', filled(config('app.key')), 'fail', 'Jalankan php artisan key:generate.'],
            ['APP_URL memakai https', str_starts_with((string) config('app.url'), 'https://'), $production ? 'fail' : 'warn', 'Set APP_URL=https://domain-anda.'],
            ['Cookie sesi aman', (bool) config('session.secure') || ! $production, 'fail', 'Set SESSION_SECURE_COOKIE=true.'],
            ['Sesi tidak di dalam cookie/array', in_array(config('session.driver'), ['database', 'redis', 'file'], true), 'fail', 'Pakai SESSION_DRIVER=database atau redis.'],
            ['CSP aktif', (bool) config('crm.security.csp'), $production ? 'fail' : 'warn', 'Set CSP_ENABLED=true (aktif otomatis di produksi).'],
            ['Antrean bukan sync', config('queue.default') !== 'sync', $production ? 'fail' : 'warn', 'Set QUEUE_CONNECTION=database dan jalankan queue:work.'],
            ['Email bukan log/array', ! in_array(config('mail.default'), ['log', 'array'], true), 'warn', 'Isi MAIL_* lalu uji dengan crm:mail-test.'],
            ['WhatsApp driver', config('services.whatsapp.driver') === 'cloud' || ! $production, 'warn', 'WHATSAPP_DRIVER=log tidak mengirim pesan sungguhan.'],
            ['WhatsApp app secret (webhook)', filled(config('services.whatsapp.app_secret')) || config('services.whatsapp.driver') !== 'cloud', 'fail', 'Isi WHATSAPP_APP_SECRET agar webhook bisa diverifikasi.'],
            ['Admin awal tidak berkata sandi lemah', ! filled(config('crm.seed_admin.password')) || strlen((string) config('crm.seed_admin.password')) >= 12, 'warn', 'Kosongkan SEED_ADMIN_PASSWORD setelah seeding.'],
        ];

        $checks[] = $this->probe('Database terhubung', fn () => DB::select('select 1') !== [], 'fail', 'Periksa DB_*.');
        $checks[] = $this->probe('Migrasi terbaru', fn () => ! DB::table('migrations')->doesntExist(), 'fail', 'Jalankan php artisan migrate --force.');
        $checks[] = $this->probe('Tiga perusahaan terisi', fn () => Company::query()->count() >= 3, 'warn', 'Jalankan php artisan db:seed --class=CompanySeeder.');
        $checks[] = $this->probe('Penyimpanan privat bisa ditulis', function (): bool {
            Storage::disk('local')->put('.doctor', 'ok');

            return tap(Storage::disk('local')->get('.doctor') === 'ok', fn () => Storage::disk('local')->delete('.doctor'));
        }, 'fail', 'Pastikan storage/ bisa ditulis oleh user PHP-FPM.');

        $failed = 0;

        foreach ($checks as [$label, $ok, $level, $hint]) {
            if ($ok) {
                $this->line("  <info>✔</info> {$label}");

                continue;
            }

            $level === 'fail' ? $failed++ : null;
            $this->line('  '.($level === 'fail' ? '<error> ✘ </error>' : '<comment>!</comment>')." {$label} — {$hint}");
        }

        $this->newLine();
        $failed > 0 ? $this->error("{$failed} pemeriksaan wajib gagal.") : $this->info('Tidak ada masalah wajib.');

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return array{0: string, 1: bool, 2: string, 3: string}
     */
    private function probe(string $label, \Closure $test, string $level, string $hint): array
    {
        try {
            return [$label, (bool) $test(), $level, $hint];
        } catch (\Throwable) {
            return [$label, false, $level, $hint];
        }
    }
}
