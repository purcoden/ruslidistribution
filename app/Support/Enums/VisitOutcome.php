<?php

namespace App\Support\Enums;

enum VisitOutcome: string
{
    case Interested = 'interested';
    case NeedFollowUp = 'need_follow_up';
    case NoDecisionMaker = 'no_decision_maker';
    case NotInterested = 'not_interested';

    public function label(): string
    {
        return match ($this) {
            self::Interested => 'Tertarik',
            self::NeedFollowUp => 'Perlu follow-up',
            self::NoDecisionMaker => 'Pengambil keputusan tidak ada',
            self::NotInterested => 'Belum tertarik',
        };
    }
}
