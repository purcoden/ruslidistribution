<?php

namespace App\Modules\Sales\Support;

use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Mail\InvoiceMail;
use App\Modules\Sales\Mail\OrderReceivedMail;
use App\Modules\Sales\Mail\PaymentReminderMail;
use App\Modules\Sales\Mail\RefundMail;
use App\Modules\Sales\Mail\TierUpMail;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\PriceLevel;
use App\Modules\Sales\Models\RefundRequest;
use App\Modules\Sales\Models\SalesOrder;
use App\Support\Mail\EmailSettings;
use Illuminate\Support\Facades\Mail;

/**
 * Orders and bills by email. A mail problem is logged and never undoes the sale it is about.
 */
final class CustomerMail
{
    /** Where a customer's mail goes: the address on file, else their web store login with this company. */
    public static function address(?Customer $customer, int $companyId): ?string
    {
        return $customer ? ($customer->contactEmail() ?: CustomerAccount::query()->where('company_id', $companyId)->where('customer_id', $customer->id)->value('email')) : null;
    }

    public static function orderReceived(Company $company, SalesOrder $order): void
    {
        rescue(function () use ($company, $order) {
            if (EmailSettings::for($company)->on('order') && ($to = self::address($order->loadMissing('customer')->customer, $company->id))) {
                Mail::to($to)->send(new OrderReceivedMail($order));
            }
        });
    }

    /** After goods were sent. */
    public static function invoiceIssued(Company $company, Invoice $invoice): void
    {
        rescue(function () use ($company, $invoice) {
            if (EmailSettings::for($company)->on('invoice') && ($to = self::address($invoice->loadMissing('customer')->customer, $company->id))) {
                self::invoice($invoice, $to);
            }
        });
    }

    /** Their refund request arrived, was answered or was paid. */
    public static function refund(Company $company, RefundRequest $request): void
    {
        rescue(function () use ($company, $request) {
            if (EmailSettings::for($company)->on('refund') && ($to = self::address($request->loadMissing('customer')->customer, $company->id))) {
                Mail::to($to)->send(new RefundMail($request->withoutRelations(), $request->status));
            }
        });
    }

    public static function movedUp(Company $company, CustomerProfile $profile, PriceLevel $level): void
    {
        rescue(function () use ($company, $profile, $level) {
            if (EmailSettings::for($company)->on('tier') && ($to = self::address($profile->loadMissing('customer')->customer, $company->id))) {
                Mail::to($to)->send(new TierUpMail($profile->withoutRelations(), $level->withoutRelations(), $level->prices()->distinct()->count('variant_id')));
            }
        });
    }

    public static function invoice(Invoice $invoice, string $to): void
    {
        Mail::to($to)->send(new InvoiceMail($invoice->withoutRelations()));
        Invoice::query()->whereKey($invoice->id)->toBase()->update(['emailed_at' => now()]);
    }

    /**
     * Reminds customers of what is due soon or overdue, one email per customer.
     *
     * @return int how many emails were sent
     */
    public static function remind(Company $company): int
    {
        $settings = EmailSettings::for($company);
        if (! $settings->on('reminder')) {
            return 0;
        }
        ['before' => $before, 'after' => $after, 'every' => $every, 'most' => $most] = $settings->values;
        $today = today();

        $due = Invoice::query()->where('company_id', $company->id)->open()->whereNotNull('customer_id')->where('reminders_sent', '<', $most)
            ->where(fn ($q) => $q
                // Early: once, and not for invoices that were due when they were raised.
                ->when($before !== null, fn ($q) => $q->where(fn ($q) => $q->whereNull('reminded_at')->whereDate('invoice_date', '<', $today)
                    ->whereDate('due_date', '>=', $today)->whereDate('due_date', '<=', $today->copy()->addDays((int) $before))))
                ->orWhere(fn ($q) => $q->whereDate('due_date', '<=', $today->copy()->subDays((int) $after))
                    ->where(fn ($q) => $q->where('reminders_sent', 0)->orWhereDate('reminded_at', '<=', $today->copy()->subDays((int) $every)))))
            ->with('customer')->orderBy('due_date')->get();

        $sent = 0;
        foreach ($due->groupBy('customer_id') as $invoices) {
            if (! $to = self::address($invoices->first()->customer, $company->id)) {
                continue;
            }
            Mail::to($to)->send(new PaymentReminderMail($invoices->map->withoutRelations()->values()));
            foreach ($invoices as $invoice) {
                // Only overdue reminders count towards the limit.
                Invoice::query()->whereKey($invoice->id)->toBase()->update(['reminded_at' => now(), 'reminders_sent' => $invoice->reminders_sent + ($invoice->due_date->lt($today) ? 1 : 0)]);
            }
            $sent++;
        }

        return $sent;
    }
}
