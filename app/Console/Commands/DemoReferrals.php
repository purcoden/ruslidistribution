<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Support\Points;
use App\Modules\Sales\Support\Referrals;
use App\Support\CompanyContext;
use App\Support\Enums\Role;
use Database\Seeders\OrderProgressSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Two friends under your account, two people one of them referred, and one below that; all but one have bought and paid
 * for something. Turns referrals on in that shop when they are off. Running it again gives everyone in place another order, to see the points grow.
 */
#[Signature('demo:referrals {email : Email of your web store account}')]
#[Description('Put demo friends under your own web store account and let them buy, to see referral points (local only)')]
class DemoReferrals extends Command
{
    /** Name => who referred them (null: you). */
    private const PEOPLE = ['Mia Demo' => null, 'Noah Demo' => null, 'Ella Demo' => 'Mia Demo', 'Leo Demo' => 'Mia Demo', 'Zoe Demo' => 'Ella Demo'];

    private const NOT_BOUGHT = 'Noah Demo';

    public function handle(CompanyContext $context, OrderProgressSeeder $orders): int
    {
        if (! app()->environment('local')) {
            $this->error('Demo referrals only work when APP_ENV=local: they take stock and raise invoices.');

            return self::FAILURE;
        }
        $account = CustomerAccount::query()->where('email', mb_strtolower($this->argument('email')))->where('status', 'active')->first();
        if (! $account) {
            $this->error('No active web store account with this email.');

            return self::FAILURE;
        }
        $company = Company::query()->findOrFail($account->company_id);
        if (! Referrals::enabled($company)) {
            if (! Points::enabled($company)) {
                $this->error("Points are off for {$company->name}. Turn them on first in the admin panel: Settings → Web store → Points.");

                return self::FAILURE;
            }
            $company->forceFill(['referrals_on' => true, 'referral_levels' => max([0, ...Referrals::rates($company)]) > 0 ? $company->referral_levels : [0.5, 0.25, 0.1]])->save();
            $this->warn("Turned referrals on for {$company->name}. Change or stop them in Settings → Web store → Referrals.");
        }

        $mailer = Mail::getFacadeRoot();
        Mail::fake();
        try {
            return $context->using($company, function () use ($company, $account, $orders) {
                $staff = User::query()->role(Role::Administrator->value)->where('active', true)->orderBy('users.id')->first();
                if (! $staff) {
                    $this->error("{$company->name} has no active administrator.");

                    return self::FAILURE;
                }
                $buyers = array_values(array_diff(array_keys(self::PEOPLE), [self::NOT_BOUGHT]));
                $goods = $orders->goods($company, count($buyers));
                if ($goods->count() < count($buyers)) {
                    $this->error("Not enough stock in the web store. Run php artisan stock:opening --company={$company->code} --cartons=20 first.");

                    return self::FAILURE;
                }
                $you = CustomerProfile::query()->where('company_id', $company->id)->where('customer_id', $account->customer_id)->firstOrFail();
                $before = Points::balance($you);
                DB::transaction(function () use ($company, $you, $staff, $orders, $buyers, $goods) {
                    $people = [];
                    foreach (self::PEOPLE as $name => $by) {
                        $people[$name] = $this->person($company, $you, $name, $by ? $people[$by]->customer->profile : $you);
                    }
                    foreach ($buyers as $i => $name) {
                        // Around $60 each: points round down per invoice, so a single packet gives none.
                        $quantity = max(1, min((int) ceil(60 / max(1, (float) $goods[$i]['variant']->price)), intdiv($goods[$i]['pieces'], count($buyers))));
                        $orders->order($company, $people[$name], $staff, 'Demo: delivered', $goods[$i], $quantity);
                    }
                });

                $this->table(['Level', 'Points per $1', 'People', 'Your points'], array_map(array_values(...), Referrals::network($company, $you)));
                $this->info('Your points: '.$before.' → '.Points::balance($you).'. See My Account → Refer friends, and My points for the history.');

                return self::SUCCESS;
            });
        } finally {
            Mail::swap($mailer);
        }
    }

    private function person(Company $company, CustomerProfile $you, string $name, CustomerProfile $referrer): CustomerAccount
    {
        $email = 'demo-'.mb_strtolower(strtok($name, ' '))."-{$you->id}@example.com";
        if ($account = CustomerAccount::query()->where('email', $email)->with('customer')->first()) {
            return $account;
        }
        $customer = Customer::query()->create(['type' => 'individual', 'name' => $name, 'contact_name' => $name, 'email' => $email, 'phone' => '0400 000 000']);
        $profile = $customer->profiles()->create(['company_id' => $company->id, 'code' => CustomerProfile::nextCode($company->id), 'status' => 'active', 'notes' => 'Added by demo:referrals.']);
        $customer->addresses()->create(['company_id' => $company->id, 'label' => 'Delivery', 'recipient' => $name, 'phone' => '0400 000 000', 'address_line' => '1 Example Street', 'suburb' => 'Parramatta', 'state' => 'NSW', 'postcode' => '2150', 'is_default' => true]);
        Referrals::place($profile, $referrer);
        // Nobody signs in as them: the password isn't kept.
        $account = CustomerAccount::query()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'name' => $name, 'email' => $email, 'password' => bin2hex(random_bytes(12)), 'status' => 'active']);

        return $account->setRelation('customer', $customer);
    }
}
