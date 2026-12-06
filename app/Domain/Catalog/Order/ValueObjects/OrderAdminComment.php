<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Order\ValueObjects;

use DateTimeImmutable;
use Webmozart\Assert\Assert;

final readonly class OrderAdminComment
{
    public function __construct(
        public int $externalId,
        public string $content,
        public DateTimeImmutable $createdAt,
        public ?int $statusId = null,
    ) {
        Assert::greaterThan($externalId, 0, 'Comment external ID must be positive');
    }
}
