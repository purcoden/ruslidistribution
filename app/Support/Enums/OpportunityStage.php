<?php

namespace App\Support\Enums;

enum OpportunityStage: string
{
    case New = 'new';
    case Contacted = 'contacted';
    case VisitScheduled = 'visit_scheduled';
    case QuotationSent = 'quotation_sent';
    case Negotiation = 'negotiation';
    case Won = 'won';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New Lead',
            self::Contacted => 'Contacted / Qualified',
            self::VisitScheduled => 'Field Visit Scheduled',
            self::QuotationSent => 'Quotation Sent',
            self::Negotiation => 'Negotiation',
            self::Won => 'Closed Won',
            self::Lost => 'Closed Lost',
        };
    }

    public function isClosed(): bool
    {
        return $this === self::Won || $this === self::Lost;
    }

    /**
     * @return list<self>
     */
    public static function open(): array
    {
        return array_values(array_filter(self::cases(), fn (self $stage) => ! $stage->isClosed()));
    }
}
