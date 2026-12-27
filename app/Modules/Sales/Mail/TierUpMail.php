<?php

namespace App\Modules\Sales\Mail;

use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\PriceLevel;
use App\Modules\Sales\Support\PriceRule;
use App\Support\Mail\CompanyMail;
use Illuminate\Contracts\Queue\ShouldQueue;

/** Tells a trade customer they are on a higher price level now, and what it gives them. */
class TierUpMail extends CompanyMail implements ShouldQueue
{
    /** @param  int  $items  products with their own price on this level */
    public function __construct(private readonly CustomerProfile $profile, private readonly PriceLevel $level, private readonly int $items = 0)
    {
        $this->afterCommit();
    }

    protected function company(): Company
    {
        return $this->profile->loadMissing('company')->company;
    }

    protected function subjectLine(): string
    {
        return "You’ve moved up to {$this->level->name} at {$this->company()->name}";
    }

    protected function heading(): string
    {
        return "Welcome to {$this->level->name}";
    }

    protected function template(): string
    {
        return 'tier';
    }

    protected function data(): array
    {
        $customer = $this->profile->loadMissing('customer')->customer;

        return [
            'name' => $customer->contact_name ?: $customer->name, 'level' => $this->level->name, 'items' => $this->items,
            'discount' => (float) $this->level->discount_percent > 0 ? PriceRule::percent($this->level->discount_percent) : null,
        ];
    }
}
