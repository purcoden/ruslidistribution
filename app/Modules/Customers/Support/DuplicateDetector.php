<?php

namespace App\Modules\Customers\Support;

use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Models\Customer;
use App\Support\PhoneNumber;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Mencari customer yang kemungkinan sama di perusahaan aktif: NPWP, nomor telepon atau
 * WhatsApp PIC, email PIC, dan nama.
 */
final class DuplicateDetector
{
    /**
     * @param  array{name?: ?string, npwp?: ?string, phones?: list<?string>, emails?: list<?string>}  $attributes
     * @return Collection<int, array{customer: Customer, matched_on: list<string>}>
     */
    public function find(array $attributes, ?int $exceptCustomerId = null): Collection
    {
        /** @var array<int, list<string>> $reasons */
        $reasons = [];

        $npwp = Customer::normalizeNpwp($attributes['npwp'] ?? null);

        if ($npwp !== null) {
            foreach (Customer::query()->where('npwp', $npwp)->pluck('id') as $id) {
                $reasons[$id][] = 'NPWP sama';
            }
        }

        $phones = collect($attributes['phones'] ?? [])->map(fn ($p) => PhoneNumber::normalize($p))->filter()->unique()->values();

        if ($phones->isNotEmpty()) {
            $ids = Contact::query()
                ->where(fn ($q) => $q->whereIn('phone_e164', $phones)->orWhereIn('whatsapp_e164', $phones))
                ->pluck('customer_id');

            foreach ($ids as $id) {
                $reasons[$id][] = 'Nomor telepon sama';
            }
        }

        $emails = collect($attributes['emails'] ?? [])->filter()->map(fn ($e) => Str::lower(trim($e)))->unique()->values();

        if ($emails->isNotEmpty()) {
            foreach (Contact::query()->whereIn('email', $emails)->pluck('customer_id') as $id) {
                $reasons[$id][] = 'Email sama';
            }
        }

        if (filled($attributes['name'] ?? null)) {
            foreach (Customer::query()->where('name_key', Customer::makeNameKey($attributes['name']))->pluck('id') as $id) {
                $reasons[$id][] = 'Nama sama';
            }
        }

        if ($exceptCustomerId !== null) {
            unset($reasons[$exceptCustomerId]);
        }

        if ($reasons === []) {
            return collect();
        }

        $customers = Customer::query()->with('owner:id,name')->whereIn('id', array_keys($reasons))->get()->keyBy('id');

        return collect($reasons)
            ->filter(fn ($list, $id) => $customers->has($id))
            ->map(fn (array $list, int $id) => [
                'customer' => $customers[$id],
                'matched_on' => array_values(array_unique($list)),
            ])
            ->values();
    }
}
