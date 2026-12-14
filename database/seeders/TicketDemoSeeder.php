<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Models\TicketEvent;
use App\Support\CompanyContext;
use App\Support\Enums\Role;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;

/**
 * Tim IT di data contoh hanya terdaftar di BGT, tetapi tetap menerima dan mengerjakan tiket perusahaan lain.
 *
 * Data contoh Tiket IT: akun staf IT, leader IT, karyawan pemohon, HRD, dan GA, lalu tiket sebulan terakhir
 * dengan semua status, waktu respons, durasi kerja, dan kendala yang terisi (agar laporan langsung terlihat).
 *
 * Jalankan:  php artisan db:seed --class=TicketDemoSeeder
 * Aman dijalankan ulang (dilewati bila sudah ada). Sandi semua akun: "Demo12345!".
 */
class TicketDemoSeeder extends Seeder
{
    private const PASSWORD = 'Demo12345!';

    private const ISSUES = [
        ['pc', 'Laptop tidak bisa menyala', 'Layar hitam dan lampu indikator tidak menyala sejak pagi.', 'Ganti adaptor dan cek baterai'],
        ['pc', 'PC sangat lambat', 'Membuka Excel butuh beberapa menit.', 'Bersihkan startup, upgrade RAM'],
        ['network', 'Wifi lantai 2 putus-putus', 'Koneksi hilang tiap beberapa menit saat meeting.', 'Restart access point dan atur ulang channel'],
        ['network', 'Tidak bisa akses folder bersama', 'Muncul pesan network path not found.', 'Perbaiki izin share dan DNS'],
        ['email', 'Email tidak bisa terkirim', 'Pesan tertahan di outbox dengan error 550.', 'Perbaiki SPF dan bersihkan kuota mailbox'],
        ['email', 'Lupa kata sandi email', 'Tidak bisa login ke webmail.', 'Reset kata sandi dan aktifkan verifikasi dua langkah'],
        ['system', 'Aplikasi ERP error saat simpan', 'Muncul layar error 500 saat menyimpan quotation.', 'Bersihkan cache dan perbaiki izin storage'],
        ['system', 'Tidak bisa login ke sistem', 'Akun terkunci setelah salah sandi.', 'Buka kunci akun dan reset sandi'],
        ['printer', 'Printer macet', 'Kertas tertahan dan muncul garis hitam.', 'Bersihkan roller dan ganti toner'],
        ['printer', 'Scanner tidak terbaca', 'Komputer tidak mengenali scanner.', 'Pasang ulang driver'],
        ['account', 'Minta akses folder Finance', 'Perlu akses baca untuk laporan bulanan.', 'Tambahkan ke grup akses'],
        ['other', 'Proyektor ruang meeting tidak tampil', 'Layar biru saat disambung ke laptop.', 'Ganti kabel HDMI'],
    ];

    private const BLOCKERS = ['Menunggu sparepart dari vendor', 'Menunggu persetujuan pembelian perangkat', 'Menunggu akses dari user', 'Menunggu teknisi vendor internet', 'Perangkat sedang dipakai user'];

    private CompanyContext $context;

    /** @var array<string, User> */
    private array $users = [];

    public function run(CompanyContext $context): void
    {
        $this->context = $context;
        $bgt = Company::query()->where('code', 'BGT')->first();

        if ($bgt === null) {
            $this->command?->error('Jalankan db:seed biasa dulu (CompanySeeder, RolePermissionSeeder).');

            return;
        }

        if ($context->using($bgt, fn () => Ticket::query()->where('number', 'like', 'TKT/BGT/%-D%')->exists())) {
            $this->command?->info('Data contoh tiket IT sudah ada, dilewati.');

            return;
        }

        mt_srand(20261116);
        $this->makeUsers();
        $context->using($bgt, fn () => $this->seedCompany($bgt, 40));

        $bnx = Company::query()->where('code', 'BNX')->first();
        $bnx && $context->using($bnx, fn () => $this->seedCompany($bnx, 8, ['it1', 'reqbnx']));

        $this->command?->info('Data contoh tiket IT dibuat. Akun: demo.it1@, demo.it2@, demo.leader.it@, demo.karyawan1..3@, demo.karyawan.bnx@, demo.hrd@, demo.ga@binagroup.test / '.self::PASSWORD);
    }

    private function account(string $key, string $name, string $email, Role|string $role, array $companies = ['BGT']): void
    {
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $user = User::query()->create(['name' => $name, 'email' => $email, 'phone' => '0812'.random_int(10000000, 99999999), 'password' => self::PASSWORD, 'active' => true]);
            $user->forceFill(['must_change_password' => false])->save();
        }

        foreach ($companies as $code) {
            $company = Company::query()->where('code', $code)->first();
            $branch = $this->context->using($company, fn () => Branch::query()->where('code', 'JKT')->first());
            $company->addMember($user, $role, $branch);
        }

        $this->users[$key] = $user;
    }

    private function makeUsers(): void
    {
        $this->account('it1', 'Rizky Staff IT', 'demo.it1@binagroup.test', 'custom_it_staff');
        $this->account('it2', 'Fajar Staff IT', 'demo.it2@binagroup.test', 'custom_it_staff');
        $this->account('leader', 'Bayu Leader IT', 'demo.leader.it@binagroup.test', 'custom_it_leader');
        $this->account('req1', 'Sinta Karyawan', 'demo.karyawan1@binagroup.test', Role::Sales, ['BGT']);
        $this->account('reqbnx', 'Lia Karyawan BNX', 'demo.karyawan.bnx@binagroup.test', Role::Sales, ['BNX']);
        $this->account('req2', 'Doni Karyawan', 'demo.karyawan2@binagroup.test', Role::Supervisor, ['BGT']);
        $this->account('req3', 'Maya Karyawan', 'demo.karyawan3@binagroup.test', Role::Sales);
        $this->account('hrd', 'Hana HRD', 'demo.hrd@binagroup.test', 'custom_hrd');
        $this->account('ga', 'Gita GA', 'demo.ga@binagroup.test', 'custom_ga');
    }

    /** @param list<string> $keys */
    private function seedCompany(Company $company, int $count, array $keys = ['it1', 'it2', 'req1', 'req2', 'req3']): void
    {
        $it = array_values(array_filter(array_map(fn ($k) => str_starts_with($k, 'it') ? $this->users[$k] : null, $keys)));
        $requesters = array_values(array_filter(array_map(fn ($k) => str_starts_with($k, 'req') ? $this->users[$k] : null, $keys)));
        $branch = Branch::query()->where('code', 'JKT')->first();
        $remote = Branch::query()->where('code', 'SBY')->first();

        for ($i = 0; $i < $count; $i++) {
            [$category, $title, $desc, $solution] = self::ISSUES[$i % count(self::ISSUES)];
            $daysAgo = $i < 7 ? 0 : random_int(1, 29);
            $created = now()->subDays($daysAgo)->setTime(8, 10 + ($i * 7) % 50)->addMinutes(random_int(0, 480));
            $created = $created->isFuture() ? now()->subMinutes(random_int(20, 120)) : $created;
            $requester = $requesters[$i % count($requesters)];
            $assignee = $it[$i % count($it)];
            $status = $daysAgo === 0 ? ['open', 'open', 'in_progress', 'blocked', 'resolved', 'in_progress', 'open'][$i % 7] : ($i % 13 === 5 ? 'cancelled' : ($daysAgo <= 2 && $i % 5 === 0 ? 'in_progress' : 'resolved'));

            $ticket = new Ticket(['branch_id' => $branch?->id, 'title' => $title, 'category' => $category, 'priority' => ['normal', 'high', 'low', 'urgent', 'normal'][$i % 5], 'description' => $desc, 'location' => ['Lantai 1 - Finance', 'Lantai 2 - Sales', 'Lantai 3 - Operasional', 'Ruang meeting'][$i % 4], 'contact_phone' => $requester->phone]);
            // Sebagian tiket berupa penugasan kunjungan ke cabang Surabaya.
            $onsite = $remote !== null && $i % 6 === 2;
            $onsite && $ticket->forceFill(['onsite' => true, 'visit_branch_id' => $remote->id, 'visit_at' => $created->copy()->addDay()->setTime(9, 30)]);
            $onsite && $ticket->title = 'Kunjungan cabang Surabaya: '.lcfirst($title);
            $ticket->requester_id = $requester->id;
            $ticket->number = sprintf('TKT/%s/%s/%04d-D%d', $company->code, $created->format('Ym'), $i + 1, $i);
            $ticket->forceFill(['created_at' => $created, 'updated_at' => $created])->save();
            $this->event($ticket, $requester, 'created', $created);

            if ($status === 'open') {
                // Sebagian sudah ditugaskan leader tetapi belum dikerjakan.
                if ($i % 2 === 0) {
                    $at = $created->copy()->addMinutes(10);
                    $ticket->forceFill(['assignee_id' => $assignee->id, 'assigned_by' => $this->users['leader']->id, 'assigned_at' => $at])->save();
                    $this->event($ticket, $this->users['leader'], 'assigned', $at, $assignee->name);
                }

                continue;
            }

            if ($status === 'cancelled') {
                $at = $created->copy()->addMinutes(random_int(5, 40));
                $ticket->forceFill(['status' => 'cancelled', 'cancel_reason' => 'Masalah sudah teratasi sendiri', 'updated_at' => $at])->save();
                $this->event($ticket, $requester, 'cancelled', $at, 'Masalah sudah teratasi sendiri');

                continue;
            }

            $started = $created->copy()->addMinutes(random_int(5, 90));
            $ticket->forceFill(['assignee_id' => $assignee->id, 'assigned_by' => $assignee->id, 'assigned_at' => $started, 'started_at' => $started]);
            $this->event($ticket, $assignee, 'started', $started);
            // Sebagian tiket punya percakapan antara pemohon dan staf IT.
            if ($i % 4 === 0) {
                $this->event($ticket, $assignee, 'comment', $started->copy()->addMinutes(3), 'Boleh dijelaskan kapan masalahnya mulai muncul?');
                $this->event($ticket, $requester, 'comment', $started->copy()->addMinutes(9), 'Mulai sejak pagi tadi setelah update.');
            }
            $cursor = $started->copy();
            $work = 0;
            $blocked = 0;
            $blocks = 0;

            if ($onsite) {
                $travel = random_int(40, 90) * 60;
                $cursor = $started->copy()->addSeconds($travel);
                $work += $travel;
                $ticket->forceFill(['arrived_at' => $cursor, 'arrived_lat' => -7.2575 + random_int(-20, 20) / 10000, 'arrived_lng' => 112.7521 + random_int(-20, 20) / 10000, 'arrived_accuracy_m' => random_int(6, 30)]);
                $this->event($ticket, $assignee, 'arrived', $cursor, $remote->name);
            }

            if ($i % 4 === 1 || $status === 'blocked') {
                $seg = random_int(10, 45) * 60;
                $cursor = $cursor->copy()->addSeconds($seg);
                $work += $seg;
                $blocks++;
                $this->event($ticket, $assignee, 'blocked', $cursor, self::BLOCKERS[$i % count(self::BLOCKERS)]);

                if ($status === 'blocked') {
                    $ticket->forceFill(['status' => 'blocked', 'work_seconds' => $work, 'blocked_at' => $cursor, 'blocked_seconds' => 0, 'block_count' => $blocks])->save();

                    continue;
                }

                $gap = random_int(40, 360) * 60;
                $cursor = $cursor->copy()->addSeconds($gap);
                $blocked += $gap;
                $this->event($ticket, $assignee, 'resumed', $cursor);
            }

            if ($status === 'in_progress') {
                $ticket->forceFill(['status' => 'in_progress', 'work_started_at' => now()->subMinutes(random_int(5, 40)), 'work_seconds' => $work, 'blocked_seconds' => $blocked, 'block_count' => $blocks])->save();

                continue;
            }

            $seg = random_int(10, 120) * 60;
            $end = $cursor->copy()->addSeconds($seg);
            $work += $seg;
            $this->event($ticket, $assignee, 'resolved', $end, $solution);
            $ticket->forceFill(['status' => 'resolved', 'work_seconds' => $work, 'blocked_seconds' => $blocked, 'block_count' => $blocks, 'resolved_at' => $end, 'resolution' => $solution, 'updated_at' => $end])->save();
        }
    }

    private function event(Ticket $ticket, User $user, string $type, CarbonInterface $at, ?string $note = null): void
    {
        (new TicketEvent(['ticket_id' => $ticket->id, 'user_id' => $user->id, 'type' => $type, 'note' => $note, 'occurred_at' => $at]))->save();
    }
}
