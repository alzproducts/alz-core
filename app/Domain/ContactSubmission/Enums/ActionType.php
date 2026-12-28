<?php

declare(strict_types=1);

namespace App\Domain\ContactSubmission\Enums;

use App\Domain\ContactSubmission\Exceptions\ActionTypeMismatchException;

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

    /**
     * @throws ActionTypeMismatchException
     */
    public function mustBe(self $expected, string $actionId): void
    {
        if ($this !== $expected) {
            throw new ActionTypeMismatchException($actionId, $expected, $this);
        }
    }
}
