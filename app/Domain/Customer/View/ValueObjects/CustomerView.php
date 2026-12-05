<?php

declare(strict_types=1);

namespace App\Domain\Customer\View\ValueObjects;

use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;

final readonly class CustomerView
{
    public IntId $id;

    public function __construct(
        int $externalId,
        public string $email,
        public string $firstName,
        public string $lastName,
        public bool $isTrade,
        public bool $isActive,
        public DateTimeImmutable $createdAt,
    ) {
        $this->id = IntId::from($externalId);
    }

    public function fullName(): string
    {
        return \mb_trim($this->firstName . ' ' . $this->lastName);
    }
}
