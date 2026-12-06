<?php

declare(strict_types=1);

namespace App\Application\Checkout\DTOs;

final readonly class VatReliefDeclarationDTO
{
    public function __construct(
        public ?bool $eligible = null,
        public ?string $name = null,
        public ?string $address = null,
        public ?string $condition = null,
        public ?string $signedAt = null,
    ) {}
}
