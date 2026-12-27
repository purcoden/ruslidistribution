<?php

namespace App\Modules\Inventory\Mail;

use App\Modules\Organization\Models\Company;
use App\Support\Mail\CompanyMail;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Items that ran out, dropped below their minimum or went over their maximum. Sent from the stock check, which only
 * marks them as reported once this went out, so it isn't queued again.
 */
class StockAlertMail extends CompanyMail
{
    /** @param  Collection<int, object>  $items  see StockAlerts::rows() */
    public function __construct(private readonly Company $forCompany, private readonly Collection $items) {}

    protected function company(): Company
    {
        return $this->forCompany;
    }

    protected function subjectLine(): string
    {
        $count = fn (string $state) => $this->items->where('state', $state)->count();
        $parts = array_filter([
            $count('out') ? $count('out').' out of stock' : null, $count('low') ? $count('low').' low' : null, $count('over') ? $count('over').' over maximum' : null,
        ]);

        return "{$this->forCompany->name} stock: ".implode(', ', $parts);
    }

    protected function heading(): string
    {
        return $this->items->count().' '.Str::plural('item', $this->items->count()).' to look at';
    }

    protected function template(): string
    {
        return 'stock';
    }

    protected function data(): array
    {
        return [
            'groups' => array_filter(['Out of stock' => $this->items->where('state', 'out'), 'Low stock' => $this->items->where('state', 'low'), 'Over maximum' => $this->items->where('state', 'over')], fn ($g) => $g->isNotEmpty()),
            'toOrder' => $this->items->whereIn('state', ['out', 'low'])->isNotEmpty(),
        ];
    }
}
