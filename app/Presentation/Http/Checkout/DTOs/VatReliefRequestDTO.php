<?php

declare(strict_types=1);

namespace App\Presentation\Http\Checkout\DTOs;

use App\Application\Checkout\DTOs\VatReliefDeclarationDTO;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
final class VatReliefRequestDTO extends Data
{
    public function __construct(
        public readonly ?bool $eligible = null,
        public readonly ?string $name = null,
        public readonly ?string $address = null,
        public readonly ?string $condition = null,
        public readonly ?string $signedAt = null,
    ) {}

    public function toDeclaration(): VatReliefDeclarationDTO
    {
        return new VatReliefDeclarationDTO(
            eligible: $this->eligible,
            name: $this->name,
            address: $this->address,
            condition: $this->condition,
            signedAt: $this->signedAt,
        );
    }
}
