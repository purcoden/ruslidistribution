<?php

namespace App\Modules\Pipeline\Actions;

use App\Models\User;
use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Models\Customer;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Pipeline\Models\StageHistory;
use App\Support\CompanyContext;
use App\Support\Enums\OpportunityStage;
use Illuminate\Support\Facades\DB;

/**
 * Membuat lead baru: customer (baru atau yang sudah ada), PIC opsional, dan opportunity
 * pada tahap New Lead. Tanpa owner, lead masuk ke Inbox Lead.
 */
final class CreateLead
{
    public function __construct(private readonly CompanyContext $context) {}

    /**
     * @param  array<string, mixed>  $data  customer_id atau customer[...], contact[...], source_id, title,
     *                                      service_types, est_value_idr, branch_id, owner_id
     */
    public function handle(array $data, ?User $actor = null): Opportunity
    {
        return DB::transaction(function () use ($data, $actor): Opportunity {
            $customer = isset($data['customer_id'])
                ? Customer::query()->findOrFail($data['customer_id'])
                : $this->createCustomer($data, $actor);

            $contact = $data['contact'] ?? [];

            if (isset($data['customer']) && array_filter($contact) !== []) {
                Contact::query()->create(['customer_id' => $customer->getKey(), 'name' => $contact['name'] ?? $customer->name] + array_intersect_key(
                    $contact,
                    array_flip(['job_title', 'phone_e164', 'whatsapp_e164', 'email', 'consent_source']),
                ));
            }

            $opportunity = new Opportunity([
                'branch_id' => $data['branch_id'] ?? $customer->branch_id,
                'customer_id' => $customer->getKey(),
                'owner_id' => $data['owner_id'] ?? null,
                'source_id' => $data['source_id'] ?? null,
                'title' => $data['title'] ?? 'Lead '.$customer->name,
                'service_types' => $data['service_types'] ?? [],
                'est_value_idr' => $data['est_value_idr'] ?? 0,
            ]);
            $opportunity->save();

            StageHistory::query()->create([
                'opportunity_id' => $opportunity->getKey(),
                'from_stage' => null,
                'to_stage' => OpportunityStage::New->value,
                'changed_by' => $actor?->getKey(),
                'note' => 'Lead dibuat',
            ]);

            return $opportunity;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createCustomer(array $data, ?User $actor): Customer
    {
        $attributes = $data['customer'];
        $attributes['branch_id'] ??= $data['branch_id'] ?? null;
        // Lead tanpa owner: customer ikut tanpa owner sampai lead ditugaskan.
        $attributes['owner_id'] ??= $data['owner_id'] ?? null;

        $customer = new Customer($attributes);
        $customer->save();

        return $customer;
    }
}
