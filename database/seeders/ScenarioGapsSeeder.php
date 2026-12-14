<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Analytics\Models\TargetPeriod;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignRecipient;
use App\Modules\Campaigns\Models\Suppression;
use App\Modules\Campaigns\Models\WaMessage;
use App\Modules\Campaigns\Models\WaNumber;
use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\DuplicateCandidate;
use App\Modules\Customers\Models\ImportBatch;
use App\Modules\Messenger\Models\MessengerTask;
use App\Modules\Notifications\Models\NotificationMute;
use App\Modules\Organization\Models\Company;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Tasks\Models\Interaction;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Models\TicketEvent;
use App\Modules\Visits\Models\GpsLog;
use App\Modules\Visits\Models\LocationCorrection;
use App\Modules\Visits\Models\Visit;
use App\Modules\Visits\Models\VisitAttachment;
use App\Modules\Visits\Models\VisitFlag;
use App\Support\CompanyContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Melengkapi data contoh untuk kondisi yang belum dicakup seeder lain: customer nonaktif/perorangan/terhapus,
 * import + keputusan duplikat, quotation kedaluwarsa/diganti, campaign sedang kirim/jeda/batal, semua status
 * penerima, semua aturan flag kunjungan, review ditolak, koreksi lokasi, status periode target, tiket dibuka kembali.
 *
 * Urutan:  db:seed --class=DemoDataSeeder, MessengerDemoSeeder, TicketDemoSeeder, lalu ScenarioGapsSeeder.
 * Aman dijalankan ulang (dilewati bila sudah ada).
 */
class ScenarioGapsSeeder extends Seeder
{
    public function run(CompanyContext $context): void
    {
        $bgt = Company::query()->where('code', 'BGT')->first();
        $sales1 = User::query()->where('email', 'demo.sales1@binagroup.test')->first();

        if ($bgt === null || $sales1 === null) {
            $this->command?->error('Jalankan DemoDataSeeder dulu.');

            return;
        }

        if ($context->using($bgt, fn () => Customer::query()->where('name', 'PT Dormant Lama Abadi')->exists())) {
            $this->command?->info('Data skenario tambahan sudah ada, dilewati.');

            return;
        }

        mt_srand(20261116);
        $context->using($bgt, function () use ($sales1) {
            $this->customers($sales1);
            $this->imports($sales1);
            $this->quotations();
            $this->campaigns($sales1);
            $this->visits();
            $this->targets();
            $this->tickets();
            $this->mutes($sales1);
            $this->misc($sales1);
        });

        $this->command?->info('Data skenario tambahan dibuat.');
    }

    private function user(string $key): User
    {
        return User::query()->where('email', "demo.$key@binagroup.test")->firstOrFail();
    }

    private function customers(User $owner): void
    {
        $branch = $owner->membershipFor(app(CompanyContext::class)->id())?->branch_id;

        $inactive = new Customer(['branch_id' => $branch, 'owner_id' => $owner->id, 'entity_type' => 'company', 'name' => 'PT Dormant Lama Abadi', 'industry' => 'Trading', 'tier' => 'C', 'city' => 'Jakarta Barat', 'status' => 'inactive', 'last_order_on' => now()->subMonths(14)->toDateString()]);
        $inactive->save();
        Contact::query()->create(['customer_id' => $inactive->id, 'name' => 'Pak Harun', 'phone_e164' => '62215550123', 'email' => 'harun@dormant.test', 'is_primary' => true, 'active' => false]);

        $person = new Customer(['branch_id' => $branch, 'owner_id' => $owner->id, 'entity_type' => 'person', 'name' => 'Bapak Gunawan Setiadi', 'tier' => 'C', 'city' => 'Depok', 'status' => 'prospect', 'transport_modes' => ['land']]);
        $person->save();
        Contact::query()->create(['customer_id' => $person->id, 'name' => 'Gunawan Setiadi', 'whatsapp_e164' => '6281388800011', 'is_primary' => true, 'active' => true, 'consent_source' => 'whatsapp']);

        $deleted = new Customer(['branch_id' => $branch, 'owner_id' => $owner->id, 'entity_type' => 'company', 'name' => 'PT Salah Input Contoh', 'status' => 'prospect', 'city' => 'Bekasi']);
        $deleted->save();
        $deleted->delete();
    }

    private function imports(User $owner): void
    {
        $branch = $owner->membershipFor(app(CompanyContext::class)->id())?->branch_id;
        $batch = ImportBatch::query()->create([
            'user_id' => $owner->id, 'branch_id' => $branch, 'file_name' => 'customer_baru_november.xlsx', 'create_leads' => true,
            'total' => 24, 'imported' => 17, 'rejected' => 4, 'duplicates' => 3,
            'rejections' => [
                ['row' => 6, 'name' => '', 'message' => 'Nama perusahaan wajib diisi.'],
                ['row' => 11, 'name' => 'PT Kontak Rusak', 'message' => 'Format nomor WhatsApp tidak valid.'],
                ['row' => 15, 'name' => 'CV Email Salah', 'message' => 'Format email tidak valid.'],
                ['row' => 22, 'name' => 'PT Tier Aneh', 'message' => 'Tier harus A, B, atau C.'],
            ],
        ]);

        $existing = Customer::query()->orderBy('id')->limit(4)->get();
        foreach ([[null, null], ['merge', $owner], ['keep_both', $owner], ['skip', $owner]] as $i => [$decision, $by]) {
            if (! isset($existing[$i])) {
                continue;
            }

            DuplicateCandidate::query()->create([
                'import_batch_id' => $batch->id, 'customer_id' => $existing[$i]->id, 'matched_on' => ['name', 'npwp', 'phone', 'name'][$i],
                'incoming' => ['name' => $existing[$i]->name.' (Persero)', 'city' => $existing[$i]->city, 'contact' => 'Staf Baru', 'phone' => '62812'.random_int(10000000, 99999999)],
                'decision' => $decision, 'decided_by' => $by?->id, 'decided_at' => $by ? now()->subDays(1) : null,
            ]);
        }
    }

    private function quotations(): void
    {
        $sent = Quotation::query()->where('status', 'sent')->orderBy('id')->get();

        if ($sent->count() >= 2) {
            $sent[0]->forceFill(['status' => 'expired', 'valid_until' => now()->subDays(5)->toDateString()])->save();

            $old = $sent[1];
            $old->forceFill(['status' => 'superseded'])->save();
            $new = $old->replicate(['number', 'status', 'parent_id', 'revision_no', 'sent_at', 'decided_at']);
            $new->forceFill(['number' => $old->number.'-R2', 'parent_id' => $old->id, 'revision_no' => 2, 'status' => 'sent', 'sent_at' => now()->subDays(2)])->save();
            foreach ($old->items()->get() as $item) {
                $item->replicate()->forceFill(['quotation_id' => $new->id])->save();
            }
        }

        Quotation::query()->where('status', 'rejected')->first()?->forceFill(['decision_note' => 'Harga kompetitor lebih rendah 8%.', 'decided_at' => now()->subDays(3)])->save();
        Quotation::query()->where('status', 'accepted')->first()?->forceFill(['decision_note' => 'Disetujui, mulai pengiriman minggu depan.', 'decided_at' => now()->subDays(4)])->save();
    }

    private function campaigns(User $owner): void
    {
        $base = ['owner_id' => $owner->id, 'branch_id' => $owner->membershipFor(app(CompanyContext::class)->id())?->branch_id, 'channel' => 'email', 'preheader' => 'Informasi layanan.', 'blocks' => [['type' => 'text', 'text' => "Yth. {{nama}},\n\nInformasi layanan terbaru Bina Group."], ['type' => 'signature']], 'audience' => ['status' => ['active']]];
        $customers = Customer::query()->whereNotNull('owner_id')->with('contacts')->orderBy('id')->limit(10)->get();

        $make = function (string $name, string $status, array $extra = []) use ($base) {
            $c = new Campaign($base + ['name' => $name, 'subject_variants' => [$name]]);
            $c->forceFill(['status' => $status, 'approved_by' => $this->user('spv.jkt')->id, 'approved_at' => now()->subDay()] + $extra)->save();

            return $c;
        };

        $sending = $make('Survei Kepuasan Q4 (sedang kirim)', 'sending', ['scheduled_at' => now()->subHour(), 'started_at' => now()->subMinutes(40)]);
        $paused = $make('Promo Trucking Desember (dijeda)', 'paused', ['scheduled_at' => now()->subDay(), 'started_at' => now()->subDay()]);
        $cancelled = $make('Webinar Ekspor (dibatalkan)', 'cancelled', ['scheduled_at' => now()->addDays(2), 'approval_note' => 'Dibatalkan, bentrok dengan agenda direksi.']);
        $make('Newsletter Oktober (ditolak approval)', 'draft', ['approved_by' => null, 'approved_at' => null, 'approval_note' => 'Ganti subjek, terlalu promosi.']);

        $plan = [
            [$sending, ['sent', 'sent', 'queued', 'queued', 'pending', 'pending']],
            [$paused, ['sent', 'queued', 'pending', 'pending']],
            [$cancelled, ['skipped', 'skipped']],
        ];

        foreach ($plan as [$campaign, $statuses]) {
            foreach ($statuses as $i => $status) {
                $customer = $customers[$i % $customers->count()];
                $contact = $customer->contacts->first();
                $r = new CampaignRecipient(['campaign_id' => $campaign->id, 'customer_id' => $customer->id, 'contact_id' => $contact?->id, 'address' => $contact?->email ?? "kontak$i@demo.test", 'name' => $contact?->name ?? 'PIC', 'subject_idx' => 0, 'token' => Str::random(40)]);
                $r->forceFill(['status' => $status, 'queued_at' => in_array($status, ['queued', 'sent'], true) ? now()->subMinutes(45) : null, 'sent_at' => $status === 'sent' ? now()->subMinutes(30) : null, 'error' => $status === 'skipped' ? 'Alamat ada di daftar berhenti berlangganan.' : null])->save();
            }
        }

        foreach ([['email', 'tidak.mau@contoh.test', 'unsubscribe'], ['email', 'bounce@contoh.test', 'bounce'], ['whatsapp', '6281200099001', 'opt_out']] as [$channel, $address, $reason]) {
            Suppression::query()->firstOrCreate(['channel' => $channel, 'address' => $address], ['reason' => $reason]);
        }

        $number = WaNumber::query()->first();
        if ($number) {
            foreach ([['Baik Pak, penawaran sudah kami kirim via email.', 'out'], ['Terima kasih, mohon ditunggu konfirmasi jadwalnya.', 'out']] as $i => [$body, $dir]) {
                $customer = $customers[$i];
                (new WaMessage(['wa_number_id' => $number->id, 'customer_id' => $customer->id, 'contact_id' => $customer->contacts->first()?->id, 'from_e164' => $number->display_phone, 'body' => $body, 'wa_message_id' => 'demo-out-'.$i, 'received_at' => now()->subHours(1 + $i), 'direction' => $dir, 'sent_by' => $owner->id, 'handled_at' => now()]))->save();
            }
        }
    }

    private function visits(): void
    {
        Storage::disk('local')->put('demo/attachment.pdf', "%PDF-1.4\n% Lampiran kunjungan contoh\n");
        $spv = $this->user('spv.jkt');
        $done = Visit::query()->where('status', 'done')->where('review', 'none')->orderBy('id')->get();
        $customers = Customer::query()->whereNotNull('lat')->orderBy('id')->skip(6)->limit(8)->get();

        // Tambahan kunjungan selesai agar semua kondisi review punya contoh.
        foreach ($customers as $i => $c) {
            $at = now()->subDays(6 + $i)->setTime(10, 0);
            $v = new Visit(['branch_id' => $c->branch_id, 'customer_id' => $c->id, 'user_id' => $c->owner_id, 'created_by' => $c->owner_id, 'scheduled_at' => $at, 'purpose' => 'Evaluasi layanan']);
            $v->forceFill(['status' => 'done', 'approval' => 'approved', 'approved_by' => $spv->id, 'approved_at' => $at->copy()->subDay(), 'review' => 'none', 'checked_in_at' => $at->copy()->addMinutes(5), 'checked_out_at' => $at->copy()->addMinutes(55)])->save();
            GpsLog::query()->create(['visit_id' => $v->id, 'user_id' => $c->owner_id, 'kind' => 'in', 'accepted' => true, 'lat' => $c->lat, 'lng' => $c->lng, 'accuracy_m' => 12, 'distance_m' => 20, 'device_id' => 'demo-device', 'ip' => '127.0.0.1', 'user_agent' => 'Demo', 'client_time' => $v->checked_in_at, 'server_time' => $v->checked_in_at, 'photo_path' => 'demo/checkin.jpg']);
            $done->push($v);
        }

        // Satu kunjungan per aturan flag agar halaman review menampilkan semuanya.
        $rules = [
            'clock_skew' => 'Selisih jam perangkat dan server 14 menit.',
            'impossible_travel' => 'Berpindah 42 km dalam 6 menit dari kunjungan sebelumnya.',
            'stale_photo' => 'Foto dibuat 3 jam sebelum check-in.',
            'out_of_radius' => 'Check-in di luar radius 150 m (jarak 410 m).',
            'offline_sync' => 'Check-in dikirim ulang setelah 2 jam offline.',
        ];

        foreach (array_keys($rules) as $i => $rule) {
            $visit = $done[$i] ?? null;
            if ($visit === null) {
                break;
            }

            VisitFlag::query()->firstOrCreate(['visit_id' => $visit->id, 'rule' => $rule], ['detail' => $rules[$rule]]);
            $visit->forceFill(['review' => 'pending'])->save();
        }

        if ($done->count() > 8) {
            $done[5]->forceFill(['review' => 'rejected', 'reviewed_by' => $spv->id, 'reviewed_at' => now()->subDay(), 'review_note' => 'Foto bukan di lokasi customer.'])->save();
            $done[8]->forceFill(['review' => 'validated', 'reviewed_by' => $spv->id, 'reviewed_at' => now()->subDays(2), 'review_note' => 'Sesuai laporan, lokasi valid.'])->save();
            $done[6]->forceFill(['review' => 'pending', 'clarification_note' => 'Mohon jelaskan durasi kunjungan yang hanya 3 menit.', 'clarification_by' => $spv->id, 'clarification_at' => now()->subHours(5), 'clarification_reply' => 'Customer sedang rapat, hanya serah terima dokumen.', 'clarification_replied_at' => now()->subHours(2)])->save();
            $done[7]?->forceFill(['returned_office_at' => now()->subHours(20), 'return_lat' => -6.2, 'return_lng' => 106.82, 'return_accuracy_m' => 21])->save();

            VisitAttachment::query()->create(['visit_id' => $done[0]->id, 'path' => 'demo/attachment.pdf', 'original_name' => 'brosur-tarif.pdf', 'mime' => 'application/pdf', 'size' => 38]);
        }

        // Percobaan check-in ditolak (di luar radius) tetap tercatat.
        $planned = Visit::query()->where('status', 'planned')->with('customer')->first();
        if ($planned?->customer) {
            GpsLog::query()->create(['visit_id' => $planned->id, 'user_id' => $planned->user_id, 'kind' => 'in', 'accepted' => false, 'lat' => $planned->customer->lat + 0.004, 'lng' => $planned->customer->lng + 0.004, 'accuracy_m' => 25, 'distance_m' => 620, 'device_id' => 'demo-device', 'ip' => '127.0.0.1', 'user_agent' => 'Demo', 'client_time' => now(), 'server_time' => now()]);
        }

        foreach (Customer::query()->whereNotNull('lat')->orderBy('id')->skip(3)->limit(2)->get() as $i => $c) {
            (new LocationCorrection(['customer_id' => $c->id, 'requested_by' => $c->owner_id, 'lat' => $c->lat + 0.0007, 'lng' => $c->lng - 0.0005, 'note' => $i ? 'Titik lama salah, kantor di seberang jalan.' : 'Koordinat bergeser setelah pindah gedung.']))
                ->forceFill(['status' => $i ? 'rejected' : 'approved', 'decided_by' => $spv->id, 'decided_at' => now()->subDays(2)])->save();
        }
    }

    private function targets(): void
    {
        $manager = $this->user('manager');
        $spv = $this->user('spv.jkt');

        foreach ([[1, 'submitted', null], [2, 'returned', 'Target omzet Surabaya terlalu rendah, mohon naikkan 15%.'], [3, 'draft', null]] as [$ahead, $status, $note]) {
            $month = now()->addMonths($ahead)->startOfMonth()->toDateString();
            TargetPeriod::query()->updateOrCreate(['month' => $month], [
                'status' => $status, 'submitted_by' => $status === 'draft' ? null : $spv->id, 'submitted_at' => $status === 'draft' ? null : now()->subDay(),
                'decided_by' => $status === 'returned' ? $manager->id : null, 'decided_at' => $status === 'returned' ? now()->subHours(6) : null, 'note' => $note,
            ]);
        }
    }

    private function tickets(): void
    {
        $leader = User::query()->where('email', 'demo.leader.it@binagroup.test')->first();
        $ticket = Ticket::query()->where('status', 'resolved')->whereNotNull('assignee_id')->orderByDesc('id')->first();

        if ($ticket === null || $leader === null) {
            return;
        }

        $at = now()->subHours(3);
        $ticket->forceFill(['status' => 'open', 'resolved_at' => null, 'work_started_at' => null, 'reopen_count' => 1])->save();
        (new TicketEvent(['ticket_id' => $ticket->id, 'user_id' => $ticket->requester_id, 'type' => 'reopened', 'note' => 'Masalah muncul lagi setelah restart.', 'occurred_at' => $at]))->save();
        (new TicketEvent(['ticket_id' => $ticket->id, 'user_id' => $leader->id, 'type' => 'assigned', 'note' => $ticket->assignee?->name, 'occurred_at' => $at->copy()->addMinutes(8)]))->save();
    }

    private function mutes(User $user): void
    {
        foreach (['wa_reply', 'task_assigned'] as $type) {
            NotificationMute::query()->firstOrCreate(['user_id' => $user->id, 'type' => $type]);
        }
    }

    private function misc(User $sales): void
    {
        $customer = Customer::query()->where('owner_id', $sales->id)->first();
        $customer && (new Interaction(['customer_id' => $customer->id, 'user_id' => $sales->id, 'kind' => 'note', 'direction' => null, 'summary' => 'Catatan internal: customer minta kontak PIC finance ditambahkan.', 'occurred_at' => now()->subDays(2)]))->save();

        // Tugas messenger gagal diantar lalu dijadwalkan ulang (tugas baru menunjuk ke induknya).
        $parent = MessengerTask::query()->where('status', 'assigned')->orderBy('id')->first();
        if ($parent) {
            $parent->forceFill(['status' => 'postponed'])->save();
            $child = $parent->replicate(['number', 'status', 'started_at', 'completed_at', 'returned_at']);
            $child->forceFill(['number' => $parent->number.'-R', 'parent_id' => $parent->id, 'status' => 'assigned', 'due_at' => now()->addDay()->setTime(10, 0)])->save();
            foreach ($parent->stops()->get() as $stop) {
                $stop->replicate()->forceFill(['task_id' => $child->id, 'status' => 'pending', 'arrived_at' => null, 'finished_at' => null])->save();
            }
        }
    }
}
