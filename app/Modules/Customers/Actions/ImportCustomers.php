<?php

namespace App\Modules\Customers\Actions;

use App\Models\User;
use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\DuplicateCandidate;
use App\Modules\Customers\Models\ImportBatch;
use App\Modules\Customers\Support\DuplicateDetector;
use App\Modules\Pipeline\Actions\CreateLead;
use App\Modules\Pipeline\Models\LeadSource;
use App\Support\Enums\EntityType;
use App\Support\Enums\Tier;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Mengimpor baris spreadsheet menjadi customer, PIC, dan (opsional) lead di Inbox Lead.
 * Baris yang mirip customer yang sudah ada tidak dibuat; ia menjadi kandidat duplikat
 * untuk diputuskan manusia.
 */
final class ImportCustomers
{
    private const MAX_STORED_REJECTIONS = 200;

    public function __construct(
        private readonly DuplicateDetector $detector,
        private readonly CreateLead $createLead,
    ) {}

    /**
     * @param  list<array<string, string>>  $rows
     */
    public function handle(User $actor, array $rows, string $fileName, ?int $branchId, bool $createLeads): ImportBatch
    {
        return DB::transaction(function () use ($actor, $rows, $fileName, $branchId, $createLeads): ImportBatch {
            $batch = new ImportBatch([
                'user_id' => $actor->getKey(),
                'branch_id' => $branchId,
                'file_name' => $fileName,
                'create_leads' => $createLeads,
                'total' => count($rows),
            ]);
            $batch->save();

            $imported = 0;
            $duplicates = 0;
            $rejections = [];

            foreach ($rows as $index => $raw) {
                $line = $index + 2; // baris 1 adalah header
                $validator = $this->validator($raw);

                if ($validator->fails()) {
                    if (count($rejections) < self::MAX_STORED_REJECTIONS) {
                        $rejections[] = ['row' => $line, 'name' => $raw['nama'] ?? '', 'message' => $validator->errors()->first()];
                    }

                    continue;
                }

                $row = $this->normalize($raw);
                $matches = $this->detector->find([
                    'name' => $row['name'],
                    'npwp' => $row['npwp'],
                    'phones' => [$row['contact']['phone'], $row['contact']['whatsapp']],
                    'emails' => [$row['contact']['email']],
                ]);

                if ($matches->isNotEmpty()) {
                    $best = $matches->sortByDesc(fn (array $m) => count($m['matched_on']))->first();

                    DuplicateCandidate::query()->create([
                        'import_batch_id' => $batch->getKey(),
                        'customer_id' => $best['customer']->getKey(),
                        'incoming' => $row,
                        'matched_on' => implode(', ', $best['matched_on']),
                    ]);
                    $duplicates++;

                    continue;
                }

                $this->createFromRow($row, $batch);
                $imported++;
            }

            $batch->forceFill([
                'imported' => $imported,
                'duplicates' => $duplicates,
                'rejected' => count($rows) - $imported - $duplicates,
                'rejections' => $rejections,
            ])->save();

            return $batch;
        });
    }

    /**
     * Buat customer, PIC, dan lead dari satu baris yang sudah dinormalisasi.
     *
     * @param  array<string, mixed>  $row
     */
    public function createFromRow(array $row, ImportBatch $batch): Customer
    {
        $customer = new Customer([
            'branch_id' => $batch->branch_id,
            'entity_type' => $row['entity_type'],
            'name' => $row['name'],
            'npwp' => $row['npwp'],
            'industry' => $row['industry'],
            'city' => $row['city'],
            'address' => $row['address'],
            'tier' => $row['tier'],
        ]);
        $customer->save();

        $this->addContact($customer, $row['contact']);

        if ($batch->create_leads) {
            $this->createLead->handle([
                'customer_id' => $customer->getKey(),
                'branch_id' => $batch->branch_id,
                'source_id' => LeadSource::query()->where('name', 'Import Excel')->value('id'),
                'title' => 'Lead '.$customer->name,
            ], $batch->user);
        }

        return $customer;
    }

    /**
     * @param  array{name: ?string, job_title: ?string, phone: ?string, whatsapp: ?string, email: ?string}  $contact
     */
    public function addContact(Customer $customer, array $contact): ?Contact
    {
        if (blank($contact['name']) && blank($contact['phone']) && blank($contact['whatsapp']) && blank($contact['email'])) {
            return null;
        }

        $model = new Contact([
            'customer_id' => $customer->getKey(),
            'name' => $contact['name'] ?: $customer->name,
            'job_title' => $contact['job_title'],
            'phone_e164' => $contact['phone'],
            'whatsapp_e164' => $contact['whatsapp'],
            'email' => $contact['email'],
            'consent_source' => 'import',
        ]);
        $model->save();

        return $model;
    }

    /**
     * @param  array<string, string>  $raw
     */
    private function validator(array $raw): \Illuminate\Validation\Validator
    {
        $clean = array_map(fn ($v) => trim((string) $v), $raw);
        $clean['npwp'] = Customer::normalizeNpwp($clean['npwp'] ?? null);
        $clean['tier'] = strtoupper($clean['tier'] ?? '');
        $clean['jenis'] = strtolower($clean['jenis'] ?? '');

        return Validator::make($clean, [
            'nama' => ['required', 'string', 'max:255'],
            'jenis' => ['nullable', Rule::in(['', 'perusahaan', 'perorangan'])],
            'npwp' => ['nullable', 'digits_between:15,16'],
            'tier' => ['nullable', Rule::in(['', ...array_column(Tier::cases(), 'value')])],
            'pic_email' => ['nullable', 'email:rfc', 'max:255'],
            'pic_telepon' => ['nullable', 'string', 'max:40', fn ($attr, $value, $fail) => filled($value) && PhoneNumber::normalize($value) === null ? $fail('Nomor telepon tidak valid.') : null],
            'pic_whatsapp' => ['nullable', 'string', 'max:40', fn ($attr, $value, $fail) => filled($value) && PhoneNumber::normalize($value) === null ? $fail('Nomor WhatsApp tidak valid.') : null],
        ], [
            'nama.required' => 'Nama wajib diisi.',
            'jenis.in' => 'Jenis harus "perusahaan" atau "perorangan".',
            'npwp.digits_between' => 'NPWP harus 15 atau 16 digit.',
            'tier.in' => 'Tier harus A, B, atau C.',
            'pic_email.email' => 'Format email PIC tidak valid.',
        ]);
    }

    /**
     * @param  array<string, string>  $raw
     * @return array<string, mixed>
     */
    private function normalize(array $raw): array
    {
        $get = fn (string $key) => filled($raw[$key] ?? null) ? trim((string) $raw[$key]) : null;

        return [
            'name' => $get('nama'),
            'entity_type' => strtolower((string) $get('jenis')) === 'perorangan' ? EntityType::Person->value : EntityType::Company->value,
            'npwp' => Customer::normalizeNpwp($get('npwp')),
            'industry' => $get('industri'),
            'city' => $get('kota'),
            'address' => $get('alamat'),
            'tier' => $get('tier') ? strtoupper($get('tier')) : null,
            'contact' => [
                'name' => $get('pic_nama'),
                'job_title' => $get('pic_jabatan'),
                'phone' => PhoneNumber::normalize($get('pic_telepon')),
                'whatsapp' => PhoneNumber::normalize($get('pic_whatsapp')),
                'email' => $get('pic_email') ? strtolower($get('pic_email')) : null,
            ],
        ];
    }
}
