<?php

declare(strict_types=1);

namespace App\Domain\ContactSubmission\Enums;

enum ContactSubmissionAnnotationField: string
{
    case IsPotentialQuote = 'is_potential_quote';
    case Notes = 'notes';
    case QuotedAt = 'quoted_at';

    public function isClearable(): bool
    {
        return true;
    }
}
