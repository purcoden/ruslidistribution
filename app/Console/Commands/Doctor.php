<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Organization\Models\Company;
use App\Support\Enums\Role;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

#[Signature('crm:doctor')]
#[Description('Check production readiness: security config, database, queue, mail, storage')]
class Doctor extends Command
{
    public function handle(): int
    {
        $production = app()->isProduction();
        $checks = [
            ['APP_ENV production', $production, 'warn', 'Set APP_ENV=production on the production server.'],
            ['APP_DEBUG off', ! config('app.debug'), $production ? 'fail' : 'warn', 'Set APP_DEBUG=false; debug mode leaks data and keys.'],
            ['APP_KEY set', filled(config('app.key')), 'fail', 'Run php artisan key:generate.'],
            ['APP_URL uses https', str_starts_with((string) config('app.url'), 'https://'), $production ? 'fail' : 'warn', 'Set APP_URL=https://your-domain.'],
            ['Secure session cookie', (bool) config('session.secure') || ! $production, 'fail', 'Set SESSION_SECURE_COOKIE=true.'],
            ['Session data encrypted', (bool) config('session.encrypt'), 'warn', 'Set SESSION_ENCRYPT=true.'],
            ['Sign-ins have a maximum age', config('crm.security.session_max_hours') > 0 && config('crm.security.session_max_hours') <= 24, 'warn', 'Set SESSION_MAX_HOURS between 1 and 24.'],
            ['Sessions not stored in cookie/array', in_array(config('session.driver'), ['database', 'redis', 'file'], true), 'fail', 'Use SESSION_DRIVER=database or redis.'],
            ['CSP enabled', (bool) config('crm.security.csp'), $production ? 'fail' : 'warn', 'Set CSP_ENABLED=true (on automatically in production).'],
            ['Queue is not sync', config('queue.default') !== 'sync', $production ? 'fail' : 'warn', 'Set QUEUE_CONNECTION=database and run queue:work.'],
            ['Mailer is not log/array', ! in_array(config('mail.default'), ['log', 'array'], true), 'warn', 'Fill in MAIL_* and test with crm:mail-test.'],
            ['Initial admin has no weak password', ! filled(config('crm.seed_admin.password')) || strlen((string) config('crm.seed_admin.password')) >= 12, 'warn', 'Clear SEED_ADMIN_PASSWORD after seeding.'],
        ];

        $checks[] = $this->probe('Database connected', fn () => DB::select('select 1') !== [], 'fail', 'Check DB_*.');
        $checks[] = $this->probe('Migrations applied', fn () => ! DB::table('migrations')->doesntExist(), 'fail', 'Run php artisan migrate --force.');
        $checks[] = $this->probe('Companies seeded', fn () => Company::query()->exists(), 'warn', 'Run php artisan db:seed.');
        $checks[] = $this->probe('GST-registered companies have an ABN', fn () => ! Company::query()->where('active', true)->where('gst_registered', true)->whereNull('abn')->exists(), 'warn', 'Add the ABN in Settings, under Company & GST.');
        $checks[] = $this->probe('Administrators use two-factor', fn () => ! User::query()
            ->where('active', true)
            ->whereNull('two_factor_confirmed_at')
            // Across every company: the roles relation would only look at the current team.
            ->whereExists(fn ($q) => $q->from('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->whereColumn('model_has_roles.model_id', 'users.id')
                ->where('model_has_roles.model_type', (new User)->getMorphClass())
                ->where('roles.name', Role::Administrator->value))
            ->exists(), 'warn', 'Ask every administrator to turn on two-factor in Account security.');
        $checks[] = $this->probe('Public storage is linked (product photos)', fn () => is_dir(public_path('storage')), 'warn', 'Photos still load, but slower. Run php artisan storage:link.');
        $checks[] = $this->probe('Private storage is writable', function (): bool {
            Storage::disk('local')->put('.doctor', 'ok');

            return tap(Storage::disk('local')->get('.doctor') === 'ok', fn () => Storage::disk('local')->delete('.doctor'));
        }, 'fail', 'Make sure storage/ is writable by the PHP-FPM user.');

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
        $failed > 0 ? $this->error("{$failed} required checks failed.") : $this->info('No required issues found.');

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
