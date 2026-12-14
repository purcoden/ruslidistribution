<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

#[Signature('crm:mail-test {to : Alamat email tujuan}')]
#[Description('Kirim email uji untuk memeriksa pengaturan SMTP di .env')]
class MailTest extends Command
{
    public function handle(): int
    {
        $to = (string) $this->argument('to');

        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->error('Alamat email tidak valid.');

            return self::FAILURE;
        }

        $this->line('Mailer: '.config('mail.default').' · Host: '.(config('mail.mailers.'.config('mail.default').'.host') ?? '—').' · Dari: '.config('mail.from.address'));

        try {
            Mail::raw('Ini email uji dari '.config('group.short_name').'. Jika Anda menerimanya, pengaturan SMTP sudah benar.', function ($m) use ($to): void {
                $m->to($to)->subject('Tes SMTP '.config('group.short_name'));
            });
        } catch (\Throwable $e) {
            $this->error('Gagal: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Terkirim ke '.$to.'. Periksa kotak masuk (dan spam).');

        return self::SUCCESS;
    }
}
