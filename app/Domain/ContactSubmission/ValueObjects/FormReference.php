<?php

declare(strict_types=1);

namespace App\Domain\ContactSubmission\ValueObjects;

use Webmozart\Assert\Assert;

/**
 * Names one form in its ticket's text and in the search a retry finds that ticket by.
 */
final readonly class FormReference
{
    private const string QUERY_SAFE_PATTERN = '/^[A-Za-z0-9]+$/D';

    private function __construct(public string $value)
    {
        Assert::regex($value, self::QUERY_SAFE_PATTERN, 'Form reference must be alphanumeric to search by it');
    }

    public static function fromSubmissionId(string $submissionId): self
    {
        return new self(\str_replace('-', '', $submissionId));
    }
}
