<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Messenger\Models\MessengerEvent;
use App\Modules\Messenger\Models\MessengerStop;
use App\Modules\Messenger\Models\MessengerTask;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Support\CompanyContext;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Data contoh khusus Messenger: akun (messenger, leader, finance, akunting, HRD, GA), tugas selama dua minggu
 * dengan semua status, checkpoint lengkap (untuk laporan), tugas gagal + jadwal ulang, dan tugas lintas perusahaan.
 *
 * Jalankan:  php artisan db:seed --class=MessengerDemoSeeder
 * Aman dijalankan ulang (dilewati bila sudah ada). Semua akun berkata sandi "Demo12345!".
 */
class MessengerDemoSeeder extends Seeder
{
    private const PASSWORD = 'Demo12345!';

    private const DESTINATIONS = [
        ['PT Samudra Niaga Lestari', 'Jl. Yos Sudarso No. 12, Jakarta Utara', 'Hendra Wijaya'], ['PT Karya Mitra Plastik', 'Kawasan Industri MM2100, Bekasi', 'Ratih Kusuma'],
        ['CV Tirta Makmur Sejahtera', 'Jl. Raya Serpong No. 5, Tangerang', 'Budi Santoso'], ['PT Indo Garment Perkasa', 'Jl. Industri Raya Blok C, Cikarang', 'Siti Rahmawati'],
        ['Bank Mandiri KCP Tanjung Priok', 'Jl. Enggano No. 1, Jakarta Utara', 'Teller 3'], ['Kantor Bea Cukai Tanjung Priok', 'Jl. Raya Pelabuhan, Jakarta Utara', 'Loket Dokumen'],
        ['Kemenkumham Jakarta Selatan', 'Jl. Rasuna Said, Jakarta Selatan', 'Petugas Legalisir'], ['PT Prima Kimia Industri', 'Jl. Raya Merak, Cilegon', 'Agus Prasetyo'],
        ['Bank BCA KCU Kelapa Gading', 'Jl. Boulevard Raya, Jakarta Utara', 'CS Bank'], ['PT Cahaya Otomotif Mandiri', 'Karawang International Industrial City', 'Dewi Lestari'],
    ];

    private const TITLES = ['Antar DO', 'Antar Bill of Lading', 'Antar invoice dan faktur pajak', 'Antar packing list', 'Antar dokumen ekspor', 'Ambil dokumen', 'Setor cek / transfer ke bank', 'Urus legalisir dokumen'];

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

        if ($context->using($bgt, fn () => MessengerTask::query()->where('number', 'like', 'MSG/BGT/%-D%')->exists())) {
            $this->command?->info('Data contoh messenger sudah ada, dilewati.');

            return;
        }

        mt_srand(20261115);
        $this->makeUsers();
        $context->using($bgt, fn () => $this->seedCompany($bgt, ['m1', 'm2', 'm3', 'leader'], 36));

        $bnx = Company::query()->where('code', 'BNX')->first();
        $bnx && $context->using($bnx, fn () => $this->seedCompany($bnx, ['m1', 'm4'], 10));

        $this->command?->info('Data contoh messenger dibuat. Akun: demo.messenger1..4@, demo.leader.messenger@, demo.finance@, demo.akunting@, demo.hrd@, demo.ga@binagroup.test / '.self::PASSWORD);
    }

    private function account(string $key, string $name, string $email, string $role, string $branch, array $companies = ['BGT']): void
    {
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $user = User::query()->create(['name' => $name, 'email' => $email, 'phone' => '0812'.random_int(10000000, 99999999), 'password' => self::PASSWORD, 'active' => true]);
            $user->forceFill(['must_change_password' => false])->save();
        }

        foreach ($companies as $code) {
            $company = Company::query()->where('code', $code)->first();
            $company->addMember($user, $role, $this->context->using($company, fn () => Branch::query()->where('code', $branch)->first()));
        }

        $this->users[$key] = $user;
    }

    private function makeUsers(): void
    {
        $this->account('m1', 'Slamet Messenger', 'demo.messenger1@binagroup.test', 'custom_messenger', 'JKT', ['BGT', 'BNX']);
        $this->account('m2', 'Wahyu Messenger', 'demo.messenger2@binagroup.test', 'custom_messenger', 'JKT');
        $this->account('m3', 'Dedi Messenger', 'demo.messenger3@binagroup.test', 'custom_messenger', 'SBY');
        $this->account('m4', 'Eko Messenger', 'demo.messenger4@binagroup.test', 'custom_messenger', 'JKT', ['BNX']);
        $this->account('leader', 'Joko Leader Messenger', 'demo.leader.messenger@binagroup.test', 'custom_leader_messenger', 'JKT');
        $this->account('finance', 'Ani Finance', 'demo.finance@binagroup.test', 'custom_finance', 'JKT');
        $this->account('akunting', 'Rina Akunting', 'demo.akunting@binagroup.test', 'custom_akunting', 'JKT');
        $this->account('hrd', 'Hana HRD', 'demo.hrd@binagroup.test', 'custom_hrd', 'JKT');
        $this->account('ga', 'Gita GA', 'demo.ga@binagroup.test', 'custom_ga', 'JKT');
    }

    /** @param list<string> $messengers */
    private function seedCompany(Company $company, array $messengers, int $count): void
    {
        $requesters = array_map(fn ($k) => $this->users[$k], ['finance', 'akunting', 'hrd', 'ga', 'leader']);
        $jkt = Branch::query()->where('code', 'JKT')->first();
        $seq = 0;

        for ($i = 0; $i < $count; $i++) {
            $daysAgo = $i < 6 ? 0 : random_int(1, 13);
            $assignee = $this->users[$messengers[$i % count($messengers)]];
            $requester = $requesters[$i % count($requesters)];
            $stopCount = [1, 1, 2, 3, 1, 2][$i % 6];
            $kind = $i % 7 === 4 ? 'bank' : ($i % 9 === 5 ? 'other' : 'document');
            $created = now()->subDays($daysAgo)->setTime(8, 15 + $i % 40);
            // Hari ini: campuran status; hari lalu: hampir semuanya selesai.
            $status = $daysAgo === 0 ? ['requested', 'assigned', 'assigned', 'in_progress', 'in_progress', 'completed'][$i % 6] : ($i % 11 === 3 ? 'cancelled' : 'completed');
            $failedStop = $status === 'completed' && $i % 8 === 2 ? 0 : null;

            $task = new MessengerTask([
                'branch_id' => $jkt?->id, 'requested_by' => $requester->id, 'title' => self::TITLES[$i % count(self::TITLES)].' '.self::DESTINATIONS[$i % count(self::DESTINATIONS)][0],
                'kind' => $kind, 'priority' => $i % 10 === 0 ? 'urgent' : 'normal', 'notes' => $i % 3 === 0 ? 'Hubungi PIC sebelum berangkat.' : null,
                'proof' => ['photo' => true, 'receiver' => true, 'signature' => $i % 5 === 0], 'due_at' => $created->copy()->setTime(14 + $i % 4, 0),
            ]);
            $task->requested_by = $requester->id;
            $task->number = sprintf('MSG/%s/%s/%04d-D%d', $company->code, $created->format('Ym'), ++$seq, $i);
            $task->forceFill([
                'assignee_id' => $status === 'requested' ? null : $assignee->id, 'assigned_by' => $status === 'requested' ? null : $requesters[($i + 1) % count($requesters)]->id,
                'assigned_at' => $status === 'requested' ? null : $created->copy()->addMinutes(10), 'status' => $status === 'completed' ? 'in_progress' : $status,
                'cancel_reason' => $status === 'cancelled' ? 'Dokumen belum siap' : null, 'created_at' => $created, 'updated_at' => $created,
            ])->save();

            $cursor = $created->copy()->addMinutes(35 + $i % 20);
            $opened = 0;

            for ($s = 0; $s < $stopCount; $s++) {
                [$name, $address, $pic] = self::DESTINATIONS[($i + $s * 3) % count(self::DESTINATIONS)];
                $stop = new MessengerStop(['seq' => $s + 1, 'name' => $name, 'address' => $address, 'pic_name' => $pic, 'pic_phone' => '0812'.random_int(10000000, 99999999), 'items' => 'DO No. '.random_int(100, 999).', packing list, invoice']);
                $stop->forceFill(['task_id' => $task->id])->save();

                $reachable = $status === 'completed' || ($status === 'in_progress' && $s <= ($i % 2));

                if (! $reachable) {
                    continue;
                }

                $travel = random_int(18, 55);
                $arrived = $cursor->copy()->addMinutes($travel);
                $this->event($task, $stop, $assignee, 'arrive', $arrived, $i);
                $opened++;
                $stop->forceFill(['status' => 'arrived', 'arrived_at' => $arrived, 'arrived_lat' => -6.12 + $s / 100, 'arrived_lng' => 106.88 + $s / 100, 'arrived_accuracy_m' => random_int(6, 30)])->save();

                $stillOpen = $status === 'in_progress' && $s === ($i % 2);

                if ($stillOpen) {
                    break;
                }

                $finished = $arrived->copy()->addMinutes(random_int(8, 35));

                if ($failedStop === $s) {
                    $stop->forceFill(['status' => 'failed', 'finished_at' => $finished, 'fail_reason' => ['Penerima tidak ada', 'Kantor tutup', 'Dokumen ditolak penerima'][$i % 3], 'finished_lat' => -6.12, 'finished_lng' => 106.88])->save();
                    $this->event($task, $stop, $assignee, 'fail', $finished, $i);
                } else {
                    $withPhoto = $i % 7 !== 1;
                    $stop->forceFill(['status' => 'done', 'finished_at' => $finished, 'finished_lat' => -6.12, 'finished_lng' => 106.88, 'finished_accuracy_m' => random_int(6, 30), 'receiver_name' => ['Bu Ratih', 'Pak Hendra', 'Satpam', 'Teller Bank', 'Mbak Dewi'][($i + $s) % 5], 'proof_incomplete' => ! $withPhoto])->save();
                    $this->event($task, $stop, $assignee, 'finish', $finished, $i);
                }

                $cursor = $finished;
            }

            if ($status === 'completed') {
                $returned = $cursor->copy()->addMinutes(random_int(20, 50));
                $this->event($task, null, $assignee, 'return', $returned, $i);
                $task->forceFill(['status' => 'completed', 'started_at' => $created->copy()->addMinutes(60), 'returned_at' => $returned, 'completed_at' => $returned, 'return_lat' => -6.2, 'return_lng' => 106.8, 'return_accuracy_m' => 12])->save();

                // Tujuan yang gagal dijadwalkan ulang ke esok hari.
                if ($failedStop !== null) {
                    $child = new MessengerTask(['branch_id' => $jkt?->id, 'requested_by' => $requester->id, 'title' => $task->title.' (jadwal ulang)', 'kind' => $kind, 'priority' => 'normal', 'proof' => $task->proof, 'due_at' => now()->addDay()->setTime(11, 0)]);
                    $child->requested_by = $requester->id;
                    $child->forceFill(['parent_id' => $task->id, 'assignee_id' => $assignee->id, 'assigned_by' => $task->assigned_by, 'assigned_at' => now(), 'status' => 'assigned', 'number' => $task->number.'-R1'])->save();
                    (new MessengerStop(['seq' => 1, 'name' => self::DESTINATIONS[$i % count(self::DESTINATIONS)][0], 'address' => self::DESTINATIONS[$i % count(self::DESTINATIONS)][1], 'note' => 'Jadwal ulang: kantor tutup']))->forceFill(['task_id' => $child->id])->save();
                }
            } elseif ($status === 'in_progress') {
                $task->forceFill(['started_at' => $created->copy()->addMinutes(60)])->save();
            }
        }
    }

    private function event(MessengerTask $task, ?MessengerStop $stop, User $user, string $type, CarbonInterface $at, int $i): void
    {
        (new MessengerEvent([
            'task_id' => $task->id, 'stop_id' => $stop?->id, 'user_id' => $user->id, 'uuid' => (string) Str::uuid(), 'type' => $type, 'occurred_at' => $at,
            'synced_at' => $i % 9 === 4 ? $at->copy()->addMinutes(25) : $at, 'offline' => $i % 9 === 4, 'lat' => -6.12, 'lng' => 106.88, 'accuracy_m' => random_int(6, 30),
        ]))->save();
    }
}
