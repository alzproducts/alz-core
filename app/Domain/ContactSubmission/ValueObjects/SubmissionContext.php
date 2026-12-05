<?php

declare(strict_types=1);

namespace App\Domain\ContactSubmission\ValueObjects;

use DateTimeImmutable;
use Webmozart\Assert\Assert;

final readonly class SubmissionContext
{
    public function __construct(
        public DateTimeImmutable $clientTimestamp,
        public string $ipAddress,
        public ?string $pageUrl = null,
        public ?string $referrerUrl = null,
        public ?string $userAgent = null,
    ) {
        Assert::notEmpty($ipAddress, 'IP address is required');
    }
}
