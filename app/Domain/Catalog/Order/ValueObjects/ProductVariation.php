<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Order\ValueObjects;

use Webmozart\Assert\Assert;

final readonly class ProductVariation
{
    public function __construct(
        public string $name,
        public string $value,
    ) {
        Assert::notEmpty($name, 'Variation name cannot be empty');
    }

    /**
     * @param array{name: string, value: string} $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: $data['name'],
            value: $data['value'],
        );
    }

    /**
     * @return array{name: string, value: string}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'value' => $this->value,
        ];
    }
}
