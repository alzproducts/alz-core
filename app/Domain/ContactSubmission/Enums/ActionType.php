<?php

declare(strict_types=1);

namespace App\Domain\ContactSubmission\Enums;

enum ActionType: string
{
    case HelpScout = 'helpscout';
    case LeadReceived = 'lead_received';
    case QuoteIssued = 'quote_issued';

    public function label(): string
    {
        return match ($this) {
            self::HelpScout => 'HelpScout',
            self::LeadReceived => 'Lead Received',
            self::QuoteIssued => 'Quote Issued',
        };
    }
}
