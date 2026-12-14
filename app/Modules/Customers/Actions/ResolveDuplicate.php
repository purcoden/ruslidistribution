<?php

namespace App\Modules\Customers\Actions;

use App\Models\User;
use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Models\DuplicateCandidate;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Keputusan atas kandidat duplikat dari import:
 * - merge: lengkapi customer yang ada (field kosong, PIC baru) tanpa membuat customer baru.
 * - keep_both: bukan duplikat, buat customer baru.
 * - skip: abaikan baris ini.
 */
final class ResolveDuplicate
{
    public const DECISIONS = ['merge', 'keep_both', 'skip'];

    public function __construct(private readonly ImportCustomers $import) {}

    public function handle(DuplicateCandidate $candidate, string $decision, User $actor): DuplicateCandidate
    {
        if (! in_array($decision, self::DECISIONS, true)) {
            throw new InvalidArgumentException('Keputusan tidak dikenal.');
        }

        if (! $candidate->isPending()) {
            return $candidate;
        }

        return DB::transaction(function () use ($candidate, $decision, $actor): DuplicateCandidate {
            $row = $candidate->incoming;

            match ($decision) {
                'merge' => $this->merge($candidate, $row),
                'keep_both' => $this->import->createFromRow($row, $candidate->batch),
                default => null,
            };

            $candidate->forceFill([
                'decision' => $decision,
                'decided_by' => $actor->getKey(),
                'decided_at' => now(),
            ])->save();

            return $candidate;
        });
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function merge(DuplicateCandidate $candidate, array $row): void
    {
        $customer = $candidate->customer;

        foreach (['npwp', 'industry', 'city', 'address', 'tier'] as $field) {
            if (blank($customer->getAttribute($field)) && filled($row[$field] ?? null)) {
                $customer->setAttribute($field, $row[$field]);
            }
        }

        $customer->save();

        $contact = $row['contact'];
        $hasIdentifier = filled($contact['phone']) || filled($contact['whatsapp']) || filled($contact['email']);

        $alreadyThere = Contact::query()->where('customer_id', $customer->getKey())
            ->where(function ($q) use ($contact, $hasIdentifier): void {
                if (! $hasIdentifier) {
                    $q->where('name', $contact['name'] ?? '');

                    return;
                }

                $q->when($contact['phone'], fn ($w) => $w->orWhere('phone_e164', $contact['phone'])->orWhere('whatsapp_e164', $contact['phone']))
                    ->when($contact['whatsapp'], fn ($w) => $w->orWhere('phone_e164', $contact['whatsapp'])->orWhere('whatsapp_e164', $contact['whatsapp']))
                    ->when($contact['email'], fn ($w) => $w->orWhere('email', $contact['email']));
            })
            ->exists();

        if (! $alreadyThere) {
            $this->import->addContact($customer, $contact);
        }
    }
}
