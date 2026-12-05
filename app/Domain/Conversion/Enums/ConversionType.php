<?php

declare(strict_types=1);

namespace App\Domain\Conversion\Enums;

enum ConversionType: string
{
    case LeadReceived = 'lead_received';
    case QuoteIssued = 'quote_issued';
}
