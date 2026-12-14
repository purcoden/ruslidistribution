<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Analytics\Models\Target;
use App\Modules\Analytics\Models\TargetPeriod;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignClick;
use App\Modules\Campaigns\Models\CampaignRecipient;
use App\Modules\Campaigns\Models\CampaignTemplate;
use App\Modules\Campaigns\Models\Suppression;
use App\Modules\Campaigns\Models\WaMessage;
use App\Modules\Campaigns\Models\WaNumber;
use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Models\Customer;
use App\Modules\Documents\Models\Document;
use App\Modules\Messenger\Models\MessengerStop;
use App\Modules\Messenger\Models\MessengerTask;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Pipeline\Models\LeadSource;
use App\Modules\Pipeline\Models\LostReason;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Pipeline\Models\StageHistory;
use App\Modules\Quotations\Actions\SaveQuotation;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationTemplate;
use App\Modules\Quotations\Models\RateInquiry;
use App\Modules\Settings\Models\MasterCurrency;
use App\Modules\Tasks\Models\Interaction;
use App\Modules\Tasks\Models\Task;
use App\Modules\Visits\Models\GpsLog;
use App\Modules\Visits\Models\LocationCorrection;
use App\Modules\Visits\Models\Visit;
use App\Modules\Visits\Models\VisitFlag;
use App\Modules\Visits\Models\VisitReport;
use App\Support\CompanyContext;
use App\Support\Enums\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Data contoh untuk semua modul (PT Bina Global Transport, sedikit untuk Binex dan Total Trans).
 * Jalankan:  php artisan db:seed --class=DemoDataSeeder
 * Aman dijalankan ulang: dilewati bila data contoh sudah ada. Semua akun contoh berkata sandi "Demo12345!".
 */
class DemoDataSeeder extends Seeder
{
    public const PASSWORD = 'Demo12345!';

    private const CUSTOMERS = [
        // nama, industri, kota, tier, cabang, lat, lng
        ['PT Samudra Niaga Lestari', 'Trading', 'Jakarta Utara', 'A', 'JKT', -6.1214, 106.8820],
        ['PT Karya Mitra Plastik', 'Manufaktur', 'Bekasi', 'A', 'JKT', -6.2383, 106.9756],
        ['CV Tirta Makmur Sejahtera', 'Makanan & Minuman', 'Tangerang', 'B', 'JKT', -6.1783, 106.6319],
        ['PT Indo Garment Perkasa', 'Tekstil', 'Cikarang', 'A', 'JKT', -6.3069, 107.1720],
        ['PT Nusantara Karet Prima', 'Komoditas', 'Jakarta Utara', 'B', 'JKT', -6.1100, 106.9000],
        ['PT Sinar Elektronik Abadi', 'Elektronik', 'Jakarta Barat', 'B', 'JKT', -6.1670, 106.7900],
        ['PT Mega Furnitur Ekspor', 'Furnitur', 'Jepara', 'C', 'JKT', -6.5890, 110.6680],
        ['CV Berkah Agro Utama', 'Agro', 'Bogor', 'C', 'JKT', -6.5950, 106.8060],
        ['PT Prima Kimia Industri', 'Kimia', 'Cilegon', 'A', 'JKT', -6.0020, 106.0110],
        ['PT Cahaya Otomotif Mandiri', 'Otomotif', 'Karawang', 'B', 'JKT', -6.3210, 107.3370],
        ['PT Jatim Packaging Sentosa', 'Kemasan', 'Sidoarjo', 'A', 'SBY', -7.4478, 112.7183],
        ['PT Mutiara Seafood Nusantara', 'Perikanan', 'Surabaya', 'B', 'SBY', -7.2096, 112.7420],
        ['CV Bumi Rempah Timur', 'Rempah', 'Malang', 'C', 'SBY', -7.9666, 112.6326],
        ['PT Gresik Baja Utama', 'Logam', 'Gresik', 'A', 'SBY', -7.1554, 112.6560],
        ['PT Sumber Pangan Jaya', 'Makanan & Minuman', 'Surabaya', 'B', 'SBY', -7.2900, 112.7340],
        ['PT Kencana Tekstil Jawa', 'Tekstil', 'Sidoarjo', 'C', 'SBY', -7.4700, 112.7000],
        ['PT Madura Garam Prima', 'Komoditas', 'Surabaya', 'C', 'SBY', -7.2300, 112.7500],
        ['PT Delta Mesin Presisi', 'Manufaktur', 'Pasuruan', 'B', 'SBY', -7.6450, 112.9070],
    ];

    private const PICS = ['Hendra Wijaya', 'Ratih Kusuma', 'Budi Santoso', 'Siti Rahmawati', 'Agus Prasetyo', 'Dewi Lestari', 'Eko Nugroho', 'Maya Anggraini', 'Rudi Hartono', 'Linda Susanti', 'Fajar Ramadhan', 'Yuni Kartika'];

    private CompanyContext $context;

    /** @var array<string, User> */
    private array $users = [];

    public function run(CompanyContext $context): void
    {
        $this->context = $context;

        if (User::query()->where('email', 'demo.sales1@binagroup.test')->exists()) {
            $this->command?->info('Data contoh sudah ada, dilewati.');

            return;
        }

        mt_srand(20261114);
        $bgt = Company::query()->where('code', 'BGT')->first();

        if ($bgt === null) {
            $this->command?->error('Jalankan db:seed biasa dulu (CompanySeeder, RolePermissionSeeder).');

            return;
        }

        $this->seedCurrencyRates();
        $this->makeUsers();
        $context->using($bgt, fn () => $this->seedBgt());

        foreach (['BNX' => 'demo.bnx@binagroup.test', 'TTL' => 'demo.ttl@binagroup.test'] as $code => $email) {
            $company = Company::query()->where('code', $code)->first();
            $company && $context->using($company, fn () => $this->seedSmall($company, $email));
        }

        $this->command?->info('Data contoh dibuat. Masuk dengan demo.manager@binagroup.test / '.self::PASSWORD);
    }

    /** Kurs awal sekadar indikatif; kurs otomatis menimpanya saat currency:sync jalan. */
    private function seedCurrencyRates(): void
    {
        foreach (['USD' => 16000, 'SGD' => 12000, 'EUR' => 17500, 'CNY' => 2250] as $code => $rate) {
            MasterCurrency::query()->where('code', $code)->whereNull('rate_idr')->update(['rate_idr' => $rate, 'rate_updated_at' => now()]);
        }
    }

    private function user(string $key, string $name, string $email, Role|string $role, ?string $branchCode, array $companies = ['BGT']): User
    {
        $user = User::query()->create(['name' => $name, 'email' => $email, 'phone' => '0812'.random_int(10000000, 99999999), 'password' => self::PASSWORD, 'active' => true]);
        $user->forceFill(['must_change_password' => false])->save();

        foreach ($companies as $code) {
            $company = Company::query()->where('code', $code)->first();
            $branch = $branchCode ? $this->context->using($company, fn () => Branch::query()->where('code', $branchCode)->first()) : null;
            $company->addMember($user, $role, $branch);
        }

        return $this->users[$key] = $user;
    }

    private function makeUsers(): void
    {
        $this->user('manager', 'Bambang Manager', 'demo.manager@binagroup.test', Role::Manager, 'JKT');
        $this->user('spv_jkt', 'Siska Supervisor', 'demo.spv.jkt@binagroup.test', Role::Supervisor, 'JKT');
        $this->user('spv_sby', 'Tono Supervisor', 'demo.spv.sby@binagroup.test', Role::Supervisor, 'SBY');
        $this->user('sales1', 'Dimas Prasetyo', 'demo.sales1@binagroup.test', Role::Sales, 'JKT');
        $this->user('sales2', 'Ayu Lestari', 'demo.sales2@binagroup.test', Role::Sales, 'JKT');
        $this->user('sales3', 'Yoga Hartanto', 'demo.sales3@binagroup.test', Role::Sales, 'JKT');
        $this->user('sales4', 'Rina Wulandari', 'demo.sales4@binagroup.test', Role::Sales, 'SBY');
        $this->user('sales5', 'Joko Susilo', 'demo.sales5@binagroup.test', Role::Sales, 'SBY');
        $this->user('msg1', 'Slamet Messenger', 'demo.messenger1@binagroup.test', 'custom_messenger', 'JKT', ['BGT', 'BNX']);
        $this->user('msg2', 'Wahyu Messenger', 'demo.messenger2@binagroup.test', 'custom_messenger', 'SBY');
        $this->user('leader', 'Joko Leader Messenger', 'demo.leader.messenger@binagroup.test', 'custom_leader_messenger', 'JKT');
        $this->user('finance', 'Ani Finance', 'demo.finance@binagroup.test', 'custom_finance', 'JKT');
        $this->user('hrd', 'Hana HRD', 'demo.hrd@binagroup.test', 'custom_hrd', 'JKT');
        $this->user('ga', 'Gita GA', 'demo.ga@binagroup.test', 'custom_ga', 'JKT');
        $this->user('bnx', 'Sales Binex', 'demo.bnx@binagroup.test', Role::Sales, 'JKT', ['BNX']);
        $this->user('ttl', 'Sales Total Trans', 'demo.ttl@binagroup.test', Role::Sales, 'JKT', ['TTL']);
    }

    private function seedBgt(): void
    {
        $branches = Branch::query()->get()->keyBy('code');
        $sales = ['JKT' => [$this->users['sales1'], $this->users['sales2'], $this->users['sales3']], 'SBY' => [$this->users['sales4'], $this->users['sales5']]];
        $sources = LeadSource::query()->pluck('id', 'name');
        $reasons = LostReason::query()->pluck('id')->all();

        // ---- Customer, PIC, opportunity, interaksi ----
        $customers = [];
        $counter = ['JKT' => 0, 'SBY' => 0];

        foreach (self::CUSTOMERS as $i => [$name, $industry, $city, $tier, $code, $lat, $lng]) {
            $owner = $sales[$code][$counter[$code]++ % count($sales[$code])];
            $active = $i % 3 !== 2;

            $customer = new Customer([
                'branch_id' => $branches[$code]->id, 'owner_id' => $owner->id, 'entity_type' => 'company', 'name' => $name,
                'npwp' => '0'.random_int(1, 9).'.'.random_int(100, 999).'.'.random_int(100, 999).'.'.random_int(1, 9).'-'.random_int(100, 999).'.'.random_int(100, 999),
                'industry' => $industry, 'tier' => $tier, 'city' => $city, 'address' => 'Jl. '.['Yos Sudarso', 'Industri Raya', 'Raya Cakung', 'Gatot Subroto', 'Perak Timur'][$i % 5].' No. '.random_int(1, 99).', '.$city,
                'lat' => $lat, 'lng' => $lng, 'transport_modes' => [['sea'], ['sea', 'air'], ['sea', 'land']][$i % 3],
                'main_ports' => $code === 'JKT' ? ['Tanjung Priok'] : ['Tanjung Perak'], 'commodities' => [$industry],
                'status' => $active ? 'active' : 'prospect',
                'last_order_on' => $active ? now()->subDays($i === 4 ? 200 : random_int(5, 60))->toDateString() : null,
                'contract_ends_on' => in_array($i, [0, 8], true) ? now()->addDays(20)->toDateString() : null,
            ]);
            $customer->save();
            $customers[] = $customer;

            foreach (range(0, $i % 2) as $k) {
                $pic = self::PICS[($i + $k * 5) % count(self::PICS)];
                Contact::query()->create([
                    'customer_id' => $customer->id, 'name' => $pic, 'job_title' => $k === 0 ? 'Manajer Logistik' : 'Staf Exim',
                    'phone_e164' => '6221'.random_int(5000000, 5999999), 'whatsapp_e164' => '62812'.random_int(10000000, 99999999),
                    'email' => Str::slug($pic, '.').'@'.Str::slug($name, '').'.test', 'is_primary' => $k === 0, 'active' => true, 'consent_source' => 'kunjungan',
                ]);
            }

            $this->opportunity($customer, $owner, $i, $sources, $reasons);

            foreach (range(1, 2 + $i % 2) as $n) {
                (new Interaction([
                    'customer_id' => $customer->id, 'user_id' => $owner->id, 'kind' => ['call', 'whatsapp', 'email', 'meeting'][($i + $n) % 4], 'direction' => $n % 2 ? 'out' : 'in',
                    'summary' => ['Bahas tarif FCL 40ft ke Surabaya dan jadwal pengiriman.', 'Customer minta penawaran ulang dengan Incoterms FOB.', 'Konfirmasi dokumen ekspor dan kebutuhan trucking.', 'Meeting evaluasi layanan kuartal ini.'][($i + $n) % 4],
                    'occurred_at' => now()->subDays($n * 3 + $i % 4)->setTime(10 + $n, 15),
                ]))->save();
            }
        }

        // Lead belum ditugaskan (Inbox Lead)
        foreach ([['PT Lintas Benua Cargo', 'Website', 'JKT', 25], ['CV Anugerah Ekspor Mandiri', 'WhatsApp', 'SBY', 6], ['PT Global Spare Part', 'Referral', 'JKT', 1]] as [$name, $src, $code, $hours]) {
            $c = new Customer(['branch_id' => $branches[$code]->id, 'entity_type' => 'company', 'name' => $name, 'city' => $code === 'JKT' ? 'Jakarta' : 'Surabaya', 'status' => 'prospect']);
            $c->save();
            Contact::query()->create(['customer_id' => $c->id, 'name' => 'Admin '.$name, 'whatsapp_e164' => '62812'.random_int(10000000, 99999999), 'email' => 'info@'.Str::slug($name, '').'.test', 'is_primary' => true, 'active' => true]);
            $o = new Opportunity(['branch_id' => $branches[$code]->id, 'customer_id' => $c->id, 'source_id' => $sources[$src] ?? null, 'title' => 'Permintaan baru dari '.$src, 'service_types' => ['ocean_fcl'], 'est_value_idr' => 0]);
            $o->forceFill(['stage' => 'new', 'created_at' => now()->subHours($hours)])->save();
        }

        $this->tasks($customers);
        $this->rateInquiries($customers, $sales);
        $quotations = $this->quotations($customers);
        $this->visits($customers, $branches);
        $this->campaigns($customers, $sales);
        $this->targets();
        $this->documents($customers);
        $this->extras($customers, $quotations);
        $this->messenger($customers);
    }

    private function opportunity(Customer $customer, User $owner, int $i, $sources, array $reasons): void
    {
        $stages = ['new', 'contacted', 'visit_scheduled', 'quotation_sent', 'negotiation', 'won', 'lost', 'won', 'contacted', 'quotation_sent', 'negotiation', 'won'];
        $stage = $stages[$i % count($stages)];
        $titles = ['FCL 40ft Jakarta - Surabaya', 'Export FCL Priok - Shanghai', 'Trucking Cikarang - Priok', 'Customs clearance import', 'LCL konsolidasi Surabaya - Makassar', 'Air freight Jakarta - Singapura'];

        $o = new Opportunity([
            'branch_id' => $customer->branch_id, 'customer_id' => $customer->id, 'owner_id' => $owner->id,
            'source_id' => $sources->values()->get($i % $sources->count()), 'title' => $titles[$i % count($titles)],
            'service_types' => [['ocean_fcl'], ['ocean_fcl', 'customs'], ['trucking'], ['ocean_lcl'], ['air']][$i % 5],
            'est_value_idr' => (60 + ($i * 37) % 900) * 1_000_000,
        ]);
        $o->forceFill([
            'stage' => $stage, 'engagement' => in_array($stage, ['negotiation', 'quotation_sent'], true) ? 'responded' : 'none',
            'lost_reason_id' => $stage === 'lost' ? $reasons[$i % count($reasons)] : null,
            'next_visit_at' => $stage === 'visit_scheduled' ? now()->addDays(2)->setTime(10, 0) : null,
            'closed_at' => in_array($stage, ['won', 'lost'], true) ? now()->subDays(random_int(1, 12)) : null,
            'created_at' => now()->subDays(20 + $i),
        ])->save();

        $path = ['new', 'contacted', 'visit_scheduled', 'quotation_sent', 'negotiation', $stage];
        $previous = null;
        foreach (array_unique(array_slice($path, 0, max(1, array_search($stage, $path, true) + 1))) as $step) {
            StageHistory::query()->create(['opportunity_id' => $o->id, 'from_stage' => $previous, 'to_stage' => $step, 'changed_by' => $owner->id, 'note' => null]);
            $previous = $step;
        }
    }

    private function tasks(array $customers): void
    {
        $titles = ['Telepon konfirmasi tarif', 'Kirim ulang penawaran', 'Follow-up dokumen ekspor', 'WhatsApp jadwal kunjungan', 'Email draft kontrak', 'Cek status pengiriman'];

        foreach ($customers as $i => $customer) {
            $task = new Task([
                'customer_id' => $customer->id, 'assignee_id' => $customer->owner_id, 'type' => ['call', 'whatsapp', 'email', 'visit', 'document'][$i % 5],
                'title' => $titles[$i % count($titles)].' · '.$customer->name, 'priority' => ['high', 'medium', 'low'][$i % 3],
                'due_at' => match ($i % 4) {
                    0 => now()->setTime(15, 0), 1 => now()->subDays(2)->setTime(9, 0), 2 => now()->addDays(2)->setTime(10, 0), default => now()->subDay()->setTime(11, 0)
                },
                'origin' => $i % 5 === 0 ? 'rule:visit_done' : 'manual',
            ]);
            $task->save();

            if ($i % 4 === 3) {
                $task->forceFill(['done_at' => now()->subHours(5)])->save();
            }
        }
    }

    private function rateInquiries(array $customers, array $sales): void
    {
        $rows = [
            ['Tanjung Priok', 'Shanghai', 'Suku cadang mesin 12 ton', '1 x 40HC', 'open'], ['Tanjung Perak', 'Makassar', 'Produk makanan kemasan', '2 x 20ft', 'open'],
            ['Tanjung Priok', 'Singapura', 'Komponen elektronik', '1 x 40HC', 'answered'], ['Tanjung Perak', 'Jakarta', 'Plastik resin', '3 x 20ft', 'answered'],
            ['Jakarta', 'Surabaya', 'Furnitur', '1 x 40HC', 'closed'], ['Tanjung Priok', 'Rotterdam', 'Karet remah', '4 x 20ft', 'open'],
        ];

        foreach ($rows as $i => [$from, $to, $cargo, $volume, $status]) {
            $customer = $customers[$i * 2];
            $inquiry = new RateInquiry(['branch_id' => $customer->branch_id, 'customer_id' => $customer->id, 'requested_by' => $customer->owner_id, 'service_type' => 'ocean_fcl', 'origin' => $from, 'destination' => $to, 'cargo' => $cargo, 'volume' => $volume, 'ready_on' => now()->addDays(10)->toDateString()]);
            $inquiry->forceFill(['created_at' => now()->subHours($status === 'open' ? ($i === 5 ? 7 : 2) : 30)])->save();

            if ($status !== 'open') {
                $inquiry->forceFill(['status' => $status, 'answered_by' => $this->users['spv_jkt']->id, 'answered_at' => now()->subHours(28), 'currency' => 'IDR', 'answer_cost' => (7 + $i) * 1_000_000, 'answer_notes' => 'Tarif all-in, belum termasuk THC destination.', 'valid_until' => now()->addDays(14)->toDateString()])->save();
            }
        }
    }

    /** @return list<Quotation> */
    private function quotations(array $customers): array
    {
        $action = app(SaveQuotation::class);
        $out = [];
        $statuses = ['draft', 'sent', 'accepted', 'sent', 'rejected', 'approved', 'sent', 'draft'];

        foreach ($statuses as $i => $status) {
            $customer = $customers[$i];
            $owner = User::query()->find($customer->owner_id);
            $foreign = $i % 4 === 1;

            $q = $action->handle($owner, $customer, [
                'title' => 'Penawaran '.['Ocean Freight FCL', 'Export + Customs', 'Trucking Bulanan', 'Import LCL'][$i % 4].' '.$customer->name,
                'valid_until' => now()->addDays(14 - $i)->toDateString(), 'tax_rate' => 11, 'discount' => 0,
                'incoterm' => ['FOB', 'CIF', 'EXW'][$i % 3], 'incoterm_place' => 'Jakarta',
                'currency' => $foreign ? 'USD' : 'IDR', 'exchange_rate' => $foreign ? 16000 : 1,
                'terms' => "Pembayaran 30 hari setelah invoice.\nTarif belum termasuk asuransi.",
                'items' => array_values(array_filter([
                    ['section' => 'Ocean Freight', 'description' => 'FCL 40ft HC Tanjung Priok - Shanghai', 'unit' => 'per kontainer', 'qty' => 2 + $i % 3, 'unit_price' => $foreign ? 59375 : 9_500_000, 'unit_cost' => $foreign ? 43750 : 7_000_000],
                    ['section' => 'Ocean Freight', 'description' => 'THC Origin', 'unit' => 'per kontainer', 'qty' => 2 + $i % 3, 'unit_price' => $foreign ? 13438 : 2_150_000, 'unit_cost' => $foreign ? 9375 : 1_500_000],
                    ['section' => 'Customs Clearance', 'description' => 'Jasa PPJK', 'unit' => 'per dokumen', 'qty' => 1, 'unit_price' => $foreign ? 9375 : 1_500_000, 'unit_cost' => $foreign ? 5625 : 900_000],
                    $i % 2 === 0 ? ['section' => 'Trucking', 'description' => 'Trucking pabrik - Priok', 'unit' => 'per trip', 'qty' => 2 + $i % 3, 'unit_price' => $foreign ? 20000 : 3_200_000, 'unit_cost' => $foreign ? 14375 : 2_300_000] : null,
                ])),
            ]);

            if ($status !== 'draft') {
                $q->forceFill(['status' => $status, 'sent_at' => in_array($status, ['sent', 'accepted', 'rejected'], true) ? now()->subDays(9 - $i) : null, 'approved_by' => $this->users['spv_jkt']->id, 'approved_at' => now()->subDays(10 - $i)])->save();
            }

            $out[] = $q;
        }

        // Quotation menunggu approval: margin rendah.
        $customer = $customers[2];
        $low = $action->handle(User::query()->find($customer->owner_id), $customer, [
            'title' => 'Penawaran Khusus Margin Tipis', 'valid_until' => now()->addDays(7)->toDateString(), 'tax_rate' => 11,
            'items' => [['section' => 'Ocean Freight', 'description' => 'FCL 20ft Surabaya - Jakarta', 'unit' => 'per kontainer', 'qty' => 4, 'unit_price' => 5_000_000, 'unit_cost' => 4_800_000]],
        ]);
        $low->forceFill(['status' => 'pending_approval'])->save();
        $out[] = $low;

        QuotationTemplate::query()->create([
            'created_by' => $this->users['sales1']->id, 'name' => 'Ekspor FCL standar', 'title' => 'Penawaran Ekspor FCL', 'currency' => 'IDR', 'tax_rate' => 11, 'validity_days' => 14,
            'terms' => 'Pembayaran 30 hari setelah invoice.',
            'items' => [['section' => 'Ocean Freight', 'description' => 'FCL 40ft', 'unit' => 'per kontainer', 'qty' => 1, 'unit_price' => 9_500_000], ['section' => 'Customs Clearance', 'description' => 'Jasa PPJK', 'unit' => 'per dokumen', 'qty' => 1, 'unit_price' => 1_500_000]],
        ]);

        return $out;
    }

    private function visits(array $customers, $branches): void
    {
        Storage::disk('local')->put('demo/checkin.jpg', base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA='));
        $pcs = [
            // idx, hari relatif, status, approval, review
            [0, -2, 'done', 'approved', 'none'], [1, -1, 'done', 'approved', 'pending'], [3, 0, 'planned', 'approved', 'none'], [4, 0, 'in_progress', 'approved', 'none'],
            [5, 1, 'planned', 'pending', 'none'], [6, 2, 'planned', 'approved', 'none'], [10, -3, 'done', 'approved', 'validated'], [11, 0, 'planned', 'approved', 'none'],
            [12, 3, 'planned', 'pending', 'none'], [13, -5, 'done', 'approved', 'none'], [2, -4, 'cancelled', 'rejected', 'none'], [7, 5, 'planned', 'approved', 'none'],
        ];

        foreach ($pcs as $n => [$idx, $day, $status, $approval, $review]) {
            $customer = $customers[$idx];
            $at = now()->addDays($day)->setTime(9 + $n % 6, 0);

            $visit = new Visit(['branch_id' => $customer->branch_id, 'customer_id' => $customer->id, 'user_id' => $customer->owner_id, 'created_by' => $customer->owner_id, 'scheduled_at' => $at, 'purpose' => ['Presentasi layanan', 'Evaluasi tarif', 'Negosiasi kontrak', 'Perkenalan layanan'][$n % 4]]);
            $visit->forceFill(['status' => $status, 'approval' => $approval, 'review' => $review, 'approved_by' => $approval === 'pending' ? null : $this->users['spv_jkt']->id, 'approved_at' => $approval === 'pending' ? null : $at->copy()->subDay(), 'approval_note' => $approval === 'rejected' ? 'Bentrok dengan rapat tim.' : null])->save();

            if (in_array($status, ['done', 'in_progress'], true)) {
                $in = $at->copy()->addMinutes(7);
                $out = $in->copy()->addMinutes(48 + $n);
                $visit->forceFill(['checked_in_at' => $in, 'checked_out_at' => $status === 'done' ? $out : null])->save();

                $bad = $review === 'pending';
                GpsLog::query()->create(['visit_id' => $visit->id, 'user_id' => $customer->owner_id, 'kind' => 'in', 'accepted' => true, 'lat' => $customer->lat + 0.0003, 'lng' => $customer->lng + 0.0002, 'accuracy_m' => $bad ? 320 : 14, 'distance_m' => 38, 'device_id' => 'demo-device', 'ip' => '127.0.0.1', 'user_agent' => 'Demo', 'client_time' => $in, 'server_time' => $in, 'photo_path' => 'demo/checkin.jpg']);

                if ($status === 'done') {
                    GpsLog::query()->create(['visit_id' => $visit->id, 'user_id' => $customer->owner_id, 'kind' => 'out', 'accepted' => true, 'lat' => $customer->lat + 0.0002, 'lng' => $customer->lng, 'accuracy_m' => 18, 'distance_m' => 25, 'device_id' => 'demo-device', 'ip' => '127.0.0.1', 'user_agent' => 'Demo', 'client_time' => $out, 'server_time' => $out]);
                    VisitReport::query()->create([
                        'visit_id' => $visit->id, 'outcome' => ['interested', 'need_follow_up', 'interested', 'no_decision_maker'][$n % 4], 'services' => [['ocean_fcl'], ['ocean_fcl', 'customs'], ['trucking']][$n % 3],
                        'summary' => 'Bertemu manajer logistik, membahas kebutuhan pengiriman bulanan dan tarif kompetitor. Customer meminta penawaran tertulis.',
                        'obstacles' => $n % 2 ? 'Customer masih terikat kontrak dengan forwarder lain sampai akhir kuartal.' : null,
                        'needs_special_rate' => $n % 3 === 0, 'wants_quotation' => $n % 2 === 0, 'next_follow_up_on' => now()->addDays(5)->toDateString(),
                    ]);
                }

                if ($bad) {
                    VisitFlag::query()->create(['visit_id' => $visit->id, 'rule' => 'low_accuracy', 'detail' => 'Akurasi GPS ±320 m (batas 100 m).']);
                    VisitFlag::query()->create(['visit_id' => $visit->id, 'rule' => 'short_visit', 'detail' => 'Durasi 3 menit (minimal 5 menit).']);
                }
            }
        }

        $c = $customers[8];
        $lc = new LocationCorrection(['customer_id' => $c->id, 'requested_by' => $c->owner_id, 'lat' => $c->lat + 0.001, 'lng' => $c->lng + 0.001, 'note' => 'Pintu gerbang gudang pindah ke sisi timur.']);
        $lc->save();
    }

    private function campaigns(array $customers, array $sales): void
    {
        $owner = $this->users['sales1'];
        $number = WaNumber::query()->create(['user_id' => $owner->id, 'label' => 'WA '.$owner->name, 'display_phone' => '6281234500001', 'phone_number_id' => '1000000000001', 'active' => true]);
        WaNumber::query()->create(['user_id' => $this->users['sales4']->id, 'label' => 'WA Rina Wulandari', 'display_phone' => '6281234500002', 'phone_number_id' => '1000000000002', 'active' => true]);

        $blocks = [
            ['type' => 'heading', 'title' => 'Tarif freight terbaru untuk {{perusahaan}}', 'text' => 'Berlaku sampai akhir bulan.'],
            ['type' => 'text', 'text' => "Yth. {{nama}},\n\nKami menyampaikan **tarif terbaru** rute Jakarta - Surabaya dan Jakarta - Singapura."],
            ['type' => 'table', 'title' => 'Rute pilihan', 'text' => "Jakarta - Surabaya | 20ft | mulai Rp 4.500.000\nJakarta - Singapura | 40ft | mulai USD 380"],
            ['type' => 'button', 'label' => 'Minta penawaran', 'url' => 'https://binagroup.test/penawaran'],
            ['type' => 'signature'],
        ];

        $done = new Campaign(['branch_id' => $owner->membershipFor($this->context->id())?->branch_id, 'owner_id' => $owner->id, 'name' => 'Promo Tarif November', 'channel' => 'email', 'subject_variants' => ['Halo {{nama}}, tarif freight terbaru', 'Penawaran khusus untuk {{perusahaan}}'], 'preheader' => 'Tarif terbaru untuk rute yang sering Anda kirim.', 'blocks' => $blocks, 'audience' => ['tier' => ['A', 'B']]]);
        $done->forceFill(['status' => 'completed', 'scheduled_at' => now()->subDays(6), 'started_at' => now()->subDays(6), 'completed_at' => now()->subDays(6)->addHour()])->save();

        foreach (array_slice($customers, 0, 8) as $i => $customer) {
            $contact = $customer->contacts()->first();
            $status = ['read', 'sent', 'replied', 'delivered', 'read', 'failed', 'sent', 'read'][$i];
            $r = new CampaignRecipient(['campaign_id' => $done->id, 'customer_id' => $customer->id, 'contact_id' => $contact?->id, 'address' => $contact?->email ?? 'x'.$i.'@demo.test', 'name' => $contact?->name ?? 'PIC', 'subject_idx' => $i % 2, 'token' => Str::random(40)]);
            $r->forceFill(['status' => $status, 'sent_at' => now()->subDays(6), 'delivered_at' => $status === 'sent' ? null : now()->subDays(6), 'read_at' => in_array($status, ['read', 'replied'], true) ? now()->subDays(5) : null, 'replied_at' => $status === 'replied' ? now()->subDays(5) : null, 'clicked_at' => $i % 3 === 0 ? now()->subDays(5) : null, 'error' => $status === 'failed' ? 'Mailbox penuh.' : null])->save();

            if ($i % 3 === 0) {
                CampaignClick::query()->create(['campaign_id' => $done->id, 'recipient_id' => $r->id, 'url' => 'https://binagroup.test/penawaran']);
            }
        }

        $sched = new Campaign(['owner_id' => $owner->id, 'branch_id' => $done->branch_id, 'name' => 'Pengumuman Libur Akhir Tahun', 'channel' => 'email', 'subject_variants' => ['Jadwal layanan akhir tahun'], 'preheader' => 'Penyesuaian jadwal pengiriman.', 'blocks' => [['type' => 'heading', 'title' => 'Jadwal layanan akhir tahun', 'text' => ''], ['type' => 'text', 'text' => "Yth. {{nama}},\n\nKantor kami libur pada 25 dan 31 Desember."], ['type' => 'signature']], 'audience' => ['status' => ['active']]]);
        $sched->forceFill(['status' => 'scheduled', 'scheduled_at' => now()->addDays(3)->setTime(9, 0), 'approved_by' => $this->users['spv_jkt']->id, 'approved_at' => now()])->save();

        (new Campaign(['owner_id' => $owner->id, 'branch_id' => $done->branch_id, 'name' => 'Draft: Perkenalan Layanan Trucking', 'channel' => 'email', 'subject_variants' => ['Layanan trucking Bina Group'], 'blocks' => [['type' => 'text', 'text' => "Yth. {{nama}},\n\nTulis isi di sini."]], 'audience' => []]))->save();

        $wa = new Campaign(['owner_id' => $owner->id, 'branch_id' => $done->branch_id, 'name' => 'Blast WhatsApp Tarif', 'channel' => 'whatsapp', 'wa_number_id' => $number->id, 'wa_template' => 'penawaran_freight', 'wa_language' => 'id', 'wa_params' => ['{{nama}}', '{{company}}'], 'audience' => ['tier' => ['A']]]);
        $wa->forceFill(['status' => 'pending_approval', 'scheduled_at' => now()->addDay()->setTime(10, 0)])->save();

        CampaignTemplate::query()->create(['created_by' => $owner->id, 'name' => 'Tarif bulanan', 'preheader' => 'Tarif terbaru.', 'blocks' => $blocks]);

        foreach (array_slice($customers, 0, 4) as $i => $customer) {
            $contact = $customer->contacts()->first();
            $m = new WaMessage(['wa_number_id' => $number->id, 'customer_id' => $customer->id, 'contact_id' => $contact?->id, 'from_e164' => $contact?->whatsapp_e164 ?? '6281200000'.$i, 'body' => ['Mau tanya tarif FCL Jakarta-Surabaya untuk 2 kontainer.', 'Apakah bisa kirim minggu depan?', 'Tolong kirim penawaran resmi ya.', 'Terima kasih infonya.'][$i], 'wa_message_id' => 'demo-in-'.$i, 'received_at' => now()->subHours(2 + $i * 5)]);
            $m->save();

            if ($i === 3) {
                $m->forceFill(['handled_at' => now()->subHour()])->save();
            }
        }

        Suppression::query()->create(['channel' => 'email', 'address' => 'berhenti@contoh.test', 'reason' => 'unsubscribe']);
    }

    private function targets(): void
    {
        $sales = collect(['sales1', 'sales2', 'sales3', 'sales4', 'sales5'])->map(fn ($k) => $this->users[$k]);

        foreach ([now()->startOfMonth(), now()->subMonth()->startOfMonth()] as $month) {
            foreach ($sales as $i => $s) {
                foreach (['revenue' => (600 + $i * 100) * 1_000_000, 'new_customers' => 4, 'visits' => 20, 'quotations' => 12] as $metric => $value) {
                    (new Target(['user_id' => $s->id, 'month' => $month->toDateString(), 'metric' => $metric, 'value' => $value]))->save();
                }
            }

            TargetPeriod::query()->create(['month' => $month->toDateString(), 'status' => 'approved', 'submitted_by' => $this->users['spv_jkt']->id, 'submitted_at' => $month->copy()->subDays(3), 'decided_by' => $this->users['manager']->id, 'decided_at' => $month->copy()->subDays(2)]);
        }
    }

    private function documents(array $customers): void
    {
        foreach ([[0, 'npwp', 'NPWP Perusahaan', null], [0, 'contract', 'Kontrak Kerja Sama 2026', now()->addDays(20)], [1, 'siup', 'SIUP / NIB', now()->addMonths(10)], [3, 'contract', 'Kontrak Trucking (kedaluwarsa)', now()->subDays(10)]] as [$idx, $category, $title, $expires]) {
            $customer = $customers[$idx];
            $content = "%PDF-1.4\n% Dokumen contoh: {$title}\n";
            $path = 'documents/demo/'.Str::slug($title).'.pdf';
            Storage::disk('local')->put($path, $content);

            (new Document([
                'customer_id' => $customer->id, 'uploaded_by' => $customer->owner_id, 'category' => $category, 'title' => $title, 'original_name' => Str::slug($title).'.pdf',
                'path' => $path, 'mime' => 'application/pdf', 'size' => strlen($content), 'sha256' => hash('sha256', $content), 'expires_on' => $expires?->toDateString(),
            ]))->save();
        }
    }

    private function extras(array $customers, array $quotations): void
    {
        $notifier = app(Notifier::class);
        $notifier->send($this->users['sales1'], 'rate_answered', 'Harga dari pricing', 'Tanjung Priok → Singapura sudah dijawab.', '/rate-inquiries');
        $notifier->send($this->users['sales1'], 'wa_reply', 'Balasan WhatsApp dari Hendra Wijaya', 'Mau tanya tarif FCL Jakarta-Surabaya untuk 2 kontainer.', '/wa-inbox');
        $notifier->send($this->users['sales2'], 'visit_decision', 'Jadwal kunjungan disetujui', $customers[1]->name, '/visits');
        $notifier->send($this->users['spv_jkt'], 'quotation_approval', 'Quotation menunggu persetujuan', 'Margin di bawah batas.', '/quotations');
        $notifier->send($this->users['manager'], 'visit_review', 'Kunjungan perlu direview', 'Ada temuan integritas GPS.', '/visits?tab=review');
        $notifier->send($this->users['sales3'], 'task_assigned', 'Task baru untuk Anda', 'Telepon konfirmasi tarif', '/tasks');
    }

    private function messenger(array $customers): void
    {
        $spv = $this->users['spv_jkt'];
        $sales = $this->users['sales1'];
        $rows = [
            // judul, assignee, status, due (jam dari sekarang), stops [nama, status]
            ['Antar DO PT Samudra Niaga', 'msg1', 'assigned', 3, [['PT Samudra Niaga Lestari', 'pending']]],
            ['Antar dokumen ekspor + setor ke bank', 'msg1', 'in_progress', 2, [['PT Karya Mitra Plastik', 'done'], ['Bank Mandiri KCP Tanjung Priok', 'arrived'], ['Kantor Bea Cukai Tanjung Priok', 'pending']]],
            ['Ambil legalisir di Kemenkumham', 'msg1', 'completed', -4, [['Kemenkumham Jakarta Selatan', 'done']]],
            ['Antar BL ke CV Tirta Makmur', 'msg1', 'assigned', -2, [['CV Tirta Makmur Sejahtera', 'pending']]],
            ['Antar invoice PT Jatim Packaging', 'msg2', 'assigned', 5, [['PT Jatim Packaging Sentosa', 'pending']]],
            ['Kirim dokumen ke pelabuhan Tanjung Perak', 'msg2', 'completed', -6, [['Kantor Pelabuhan Tanjung Perak', 'done']]],
            ['Antar surat kuasa (menunggu penugasan)', null, 'requested', 8, [['PT Indo Garment Perkasa', 'pending']]],
        ];

        foreach ($rows as $i => [$title, $assignee, $status, $hours, $stops]) {
            $user = $assignee ? $this->users[$assignee] : null;
            $branch = $assignee === 'msg2' ? Branch::query()->where('code', 'SBY')->first() : Branch::query()->where('code', 'JKT')->first();
            $task = new MessengerTask(['branch_id' => $branch->id, 'requested_by' => $i % 2 ? $sales->id : $spv->id, 'title' => $title, 'kind' => str_contains($title, 'bank') ? 'bank' : 'document', 'priority' => $i === 3 ? 'urgent' : 'normal', 'notes' => 'Hubungi PIC sebelum berangkat.', 'proof' => ['photo' => true, 'receiver' => true, 'signature' => $i === 1], 'due_at' => now()->addHours($hours)]);
            $task->requested_by = $i % 2 ? $sales->id : $spv->id;
            $task->number = sprintf('MSG/BGT/%s/%04d', now()->format('Ym'), $i + 1);
            $task->forceFill(['assignee_id' => $user?->id, 'assigned_by' => $user ? $spv->id : null, 'assigned_at' => $user ? now()->subHours(6) : null, 'status' => $status === 'completed' ? 'completed' : $status])->save();

            foreach ($stops as $seq => [$name, $stopStatus]) {
                $at = now()->subHours(5)->addMinutes($seq * 40);
                $stop = new MessengerStop(['seq' => $seq + 1, 'name' => $name, 'address' => 'Jakarta', 'pic_name' => self::PICS[$seq], 'pic_phone' => '08121234567', 'items' => 'DO No. '.random_int(100, 999).', packing list']);
                $stop->forceFill(['task_id' => $task->id, 'status' => $stopStatus, 'arrived_at' => in_array($stopStatus, ['arrived', 'done'], true) ? $at : null, 'finished_at' => $stopStatus === 'done' ? $at->copy()->addMinutes(20) : null, 'receiver_name' => $stopStatus === 'done' ? 'Bu Ratih' : null])->save();
            }

            if ($status === 'in_progress' || $status === 'completed') {
                $task->forceFill(['started_at' => now()->subHours(5)])->save();
            }

            if ($status === 'completed') {
                $task->forceFill(['returned_at' => now()->subHours(3), 'completed_at' => now()->subHours(3), 'return_lat' => -6.2, 'return_lng' => 106.8])->save();
            }
        }
    }

    private function seedSmall(Company $company, string $email): void
    {
        $owner = User::query()->where('email', $email)->first();
        $branch = Branch::query()->where('code', 'JKT')->first();
        $names = $company->code === 'BNX' ? ['PT Binex Klien Satu', 'PT Binex Klien Dua', 'CV Binex Mitra'] : ['PT Total Klien Satu', 'PT Total Klien Dua', 'CV Total Mitra'];

        foreach ($names as $i => $name) {
            $c = new Customer(['branch_id' => $branch?->id, 'owner_id' => $owner->id, 'entity_type' => 'company', 'name' => $name, 'industry' => 'Trading', 'tier' => 'B', 'city' => 'Jakarta', 'status' => 'active', 'last_order_on' => now()->subDays(10 * ($i + 1))->toDateString()]);
            $c->save();
            Contact::query()->create(['customer_id' => $c->id, 'name' => self::PICS[$i], 'whatsapp_e164' => '62812'.random_int(10000000, 99999999), 'email' => 'pic'.$i.'@'.Str::slug($name, '').'.test', 'is_primary' => true, 'active' => true]);
            $o = new Opportunity(['branch_id' => $branch?->id, 'customer_id' => $c->id, 'owner_id' => $owner->id, 'title' => 'Pengiriman rutin '.$name, 'service_types' => ['ocean_fcl'], 'est_value_idr' => (100 + $i * 80) * 1_000_000]);
            $o->forceFill(['stage' => ['contacted', 'quotation_sent', 'negotiation'][$i]])->save();
            (new Task(['customer_id' => $c->id, 'assignee_id' => $owner->id, 'type' => 'call', 'title' => 'Telepon '.$name, 'due_at' => now()->addDay(), 'priority' => 'medium', 'origin' => 'manual']))->save();
        }
    }
}
