<?php

namespace App\Support\Mail;

use App\Modules\Activity\Support\Notifier;
use App\Modules\Organization\Models\Company;

/**
 * Which emails a company sends, to which staff, and when unpaid invoices are chased (Settings → Emails).
 */
final class EmailSettings
{
    /** kind => [label, who gets it and when] */
    public const KINDS = [
        'order' => ['Order received', 'To the customer, straight after an order in the web store, with how to pay.'],
        'invoice' => ['Invoice', 'To the customer when goods are sent, with the invoice as a PDF.'],
        'refund' => ['Refund', 'To the customer, when we receive their refund request, answer it or pay it.'],
        'reminder' => ['Payment reminder', 'To the customer, for invoices that are due soon or overdue.'],
        'tier' => ['Moved up a tier', 'To the customer, when they reach a higher price level or staff give them one.'],
        'products' => ['New products', 'To web store customers who agreed to news, once a day when there are new products.'],
        'stock' => ['Stock warning', 'To staff, when an item runs out, drops below its minimum or goes over its maximum.'],
    ];

    public const DEFAULTS = [
        'off' => [], 'staff' => [],
        // Days before the due date (null: no early reminder), days after it, days between repeats, and how many at most.
        'before' => 3, 'after' => 1, 'every' => 7, 'most' => 3,
    ];

    /** @param  array<string, mixed>  $values */
    private function __construct(private readonly Company $company, public readonly array $values) {}

    public static function for(Company $company): self
    {
        return new self($company, ($company->email_settings ?? []) + self::DEFAULTS);
    }

    /**
     * The emails this company can send. Only trade customers have tiers.
     *
     * @return array<string, array{string, string}>
     */
    public static function kinds(Company $company): array
    {
        return $company->isWholesale() ? self::KINDS : array_diff_key(self::KINDS, ['tier' => true]);
    }

    public function on(string $kind): bool
    {
        return ! in_array($kind, $this->values['off'], true);
    }

    /**
     * The addresses staff filled in, or the company's administrators.
     *
     * @return list<string>
     */
    public function staffRecipients(): array
    {
        return $this->values['staff'] ?: app(Notifier::class)->administrators($this->company->id)->pluck('email')->filter()->unique()->values()->all();
    }
}
