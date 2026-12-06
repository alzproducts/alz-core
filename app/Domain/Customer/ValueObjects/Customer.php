<?php

declare(strict_types=1);

namespace App\Domain\Customer\ValueObjects;

use DateTimeImmutable;

final readonly class Customer
{
    /**
     * @param array<string, mixed> $customFields
     */
    public function __construct(
        public int $id,
        public DateTimeImmutable $createdAt,
        public string $email,
        public string $firstName,
        public string $lastName,
        public ?string $companyName,
        public bool $isTrade,
        public bool $isActive,
        public ?bool $isCreditEnabled,
        public ?string $phone,
        public ?string $mobilePhone,
        public bool $acceptsMarketing,
        public ?CustomerAddress $address,
        public ?string $notes,
        public array $customFields = [],
    ) {}

    public function fullName(): string
    {
        return \mb_trim($this->firstName . ' ' . $this->lastName);
    }

    public function hasShippableAddress(): bool
    {
        return ($this->address !== null) && $this->address->isShippable();
    }
}
