<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

#[Signature('crm:mail-test {to : Recipient email address}')]
#[Description('Send a test email to check the SMTP settings in .env')]
class MailTest extends Command
{
    public function handle(): int
    {
        $to = (string) $this->argument('to');

        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->error('Invalid email address.');

            return self::FAILURE;
        }

        $this->line('Mailer: '.config('mail.default').' · Host: '.(config('mail.mailers.'.config('mail.default').'.host') ?? '—').' · From: '.config('mail.from.address'));

        try {
            Mail::raw('This is a test email from '.config('group.short_name').'. If you received it, your SMTP settings are correct.', function ($m) use ($to): void {
                $m->to($to)->subject('Tes SMTP '.config('group.short_name'));
            });
        } catch (\Throwable $e) {
            $this->error('Failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Sent to '.$to.'. Check the inbox (and spam folder).');

        return self::SUCCESS;
    }
}
