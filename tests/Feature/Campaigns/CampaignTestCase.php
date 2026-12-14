<?php

namespace Tests\Feature\Campaigns;

use App\Models\User;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignRecipient;
use App\Modules\Campaigns\Models\WaNumber;
use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Models\Customer;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

abstract class CampaignTestCase extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
        // Selalu di dalam jendela kirim (10.00 WIB) kecuali tes mengubahnya.
        $this->travelTo(now('Asia/Jakarta')->setTime(10, 0));
    }

    protected function sales(string $company = 'BGT', string $branch = 'JKT'): User
    {
        return $this->userWith([$company => [Role::Sales, $branch]]);
    }

    protected function supervisor(string $company = 'BGT', string $branch = 'JKT'): User
    {
        return $this->userWith([$company => [Role::Supervisor, $branch]]);
    }

    protected function manager(string $company = 'BGT', ?string $branch = null): User
    {
        return $this->userWith([$company => $branch ? [Role::Manager, $branch] : Role::Manager]);
    }

    /**
     * Customer beserta satu PIC bernama $name dengan email/WA.
     *
     * @param  array<string, mixed>  $customer
     * @param  array<string, mixed>  $contact
     */
    protected function customerWithContact(User $owner, string $name, array $customer = [], array $contact = [], string $company = 'BGT'): Customer
    {
        return $this->inCompany($company, function () use ($owner, $name, $customer, $contact, $company): Customer {
            $c = Customer::factory()->create($customer + ['owner_id' => $owner->id, 'branch_id' => $this->branchOf($company, 'JKT')->id, 'name' => $name]);
            Contact::query()->create($contact + ['customer_id' => $c->id, 'name' => 'PIC '.$name, 'email' => str($name)->slug().'@contoh.test', 'whatsapp_e164' => '0812'.random_int(10000000, 99999999)]);

            return $c;
        });
    }

    /** @param array<string, mixed> $override */
    protected function payload(array $override = []): array
    {
        return $override + [
            'name' => 'Promo Q4',
            'channel' => 'email',
            'subject_variants' => "Halo {{nama}}, penawaran dari {{company}}\nPenawaran khusus untuk {{perusahaan}}",
            'body' => "Yth. {{nama}},\n\nKami **{{company}}** menawarkan freight untuk {{perusahaan}}.",
        ];
    }

    /** @param array<string, mixed> $attributes */
    protected function campaignFor(User $owner, array $attributes = [], string $company = 'BGT'): Campaign
    {
        return $this->inCompany($company, fn () => Campaign::factory()->create($attributes + ['owner_id' => $owner->id, 'branch_id' => $this->branchOf($company, 'JKT')->id]));
    }

    protected function waNumber(User $user, string $phoneNumberId = '10001', string $company = 'BGT'): WaNumber
    {
        return $this->inCompany($company, fn () => WaNumber::query()->create(['user_id' => $user->id, 'label' => 'WA '.$user->name, 'display_phone' => '628111222333', 'phone_number_id' => $phoneNumberId]));
    }

    protected function fresh(Campaign $campaign, string $company = 'BGT'): Campaign
    {
        return $this->inCompany($company, fn () => Campaign::query()->findOrFail($campaign->id));
    }

    /** @return Collection<int, CampaignRecipient> */
    protected function recipients(Campaign $campaign, string $company = 'BGT')
    {
        return $this->inCompany($company, fn () => CampaignRecipient::query()->where('campaign_id', $campaign->id)->orderBy('id')->get());
    }
}
