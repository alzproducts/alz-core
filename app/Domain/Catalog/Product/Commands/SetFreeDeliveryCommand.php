<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Commands;

use App\Domain\Catalog\Product\Enums\FreeDeliveryType;
use ValueError;
use Webmozart\Assert\Assert;

final readonly class SetFreeDeliveryCommand
{
    public function __construct(
        public string|int $identifier,
        public FreeDeliveryType $freeDeliveryType,
    ) {
        if (\is_string($identifier)) {
            Assert::notEmpty(\mb_trim($identifier), 'SKU identifier cannot be empty');
        } else {
            Assert::greaterThan($identifier, 0, 'Product ID must be positive');
        }
    }

    /**
     * @throws ValueError
     */
    public static function fromInput(string|int $identifier, string $type): self
    {
        return new self($identifier, FreeDeliveryType::fromString($type));
    }

    public function isSkuIdentifier(): bool
    {
        return \is_string($this->identifier);
    }
}
