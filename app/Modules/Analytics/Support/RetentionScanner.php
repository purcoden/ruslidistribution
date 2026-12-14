<?php

namespace App\Modules\Analytics\Support;

use App\Modules\Customers\Models\Customer;
use App\Modules\Organization\Models\Company;
use App\Modules\Tasks\Models\Task;
use App\Support\CompanyContext;
use App\Support\Enums\CustomerStatus;
use App\Support\Enums\TaskPriority;
use App\Support\Enums\TaskType;
use Illuminate\Database\Eloquent\Builder;

/**
 * Menentukan customer yang perlu dijaga dan membuat task retensi tanpa duplikat.
 */
final class RetentionScanner
{
    public const ORIGIN = 'rule:retention';

    /** @return Builder<Customer> */
    public function contractsEnding(): Builder
    {
        return Customer::query()->whereNotNull('contract_ends_on')
            ->whereBetween('contract_ends_on', [now()->toDateString(), now()->addDays((int) config('crm.retention.contract_days'))->toDateString()]);
    }

    /** @return Builder<Customer> */
    public function dormant(): Builder
    {
        return Customer::query()->where('status', CustomerStatus::Active->value)->whereNotNull('last_order_on')
            ->where('last_order_on', '<', now()->subDays((int) config('crm.retention.dormant_days'))->toDateString());
    }

    /**
     * @return bool false bila sudah ada task retensi terbuka untuk customer ini
     */
    public function createTask(Customer $customer, ?int $fallbackAssignee = null): bool
    {
        $exists = Task::query()->open()->where('customer_id', $customer->getKey())->where('origin', self::ORIGIN)->exists();

        if ($exists) {
            return false;
        }

        $endingSoon = $customer->contract_ends_on !== null
            && $customer->contract_ends_on->between(now()->startOfDay(), now()->addDays((int) config('crm.retention.contract_days'))->endOfDay());

        (new Task([
            'customer_id' => $customer->getKey(),
            'assignee_id' => $customer->owner_id ?? $fallbackAssignee,
            'type' => TaskType::Call,
            'title' => 'Retensi '.$customer->name.': '.($endingSoon ? 'kontrak berakhir '.$customer->contract_ends_on->translatedFormat('j M Y') : 'lama tidak order'),
            'due_at' => now()->addDay()->setTime(9, 0),
            'priority' => TaskPriority::High,
            'origin' => self::ORIGIN,
        ]))->save();

        return true;
    }

    /**
     * Pindai seluruh perusahaan aktif (dipanggil scheduler). Hanya customer yang punya owner.
     *
     * @return int jumlah task yang dibuat
     */
    public function scanAll(CompanyContext $context): int
    {
        $created = 0;

        foreach (Company::query()->where('active', true)->get() as $company) {
            $context->using($company, function () use (&$created): void {
                foreach ([$this->contractsEnding(), $this->dormant()] as $query) {
                    foreach ($query->whereNotNull('owner_id')->lazyById(200) as $customer) {
                        $created += $this->createTask($customer) ? 1 : 0;
                    }
                }
            });
        }

        return $created;
    }
}
