<?php

declare(strict_types=1);

namespace App\Domain\Catalog\CustomFields\ValueObjects;

use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use Webmozart\Assert\Assert;

final readonly class ProductListCustomFieldValue extends AbstractCustomFieldValue
{
    /**
     * @param list<int> $productIds
     */
    public function __construct(
        ConfiguredFieldDefinition $definition,
        public array $productIds,
    ) {
        Assert::same(
            $definition->base->type,
            CustomFieldType::ProductList,
            "ProductListCustomFieldValue requires ProductList type, got '{$definition->base->type->value}'",
        );
        // @phpstan-ignore staticMethod.alreadyNarrowedType (runtime validation for external data)
        Assert::allInteger($productIds, 'ProductList values must all be integers');
        Assert::allGreaterThan($productIds, 0, 'ProductList IDs must be positive');

        parent::__construct($definition);
    }

    /**
     * @return list<int>
     */
    public function rawValue(): array
    {
        return $this->productIds;
    }

    public function isEmpty(): bool
    {
        return $this->productIds === [];
    }

    public function count(): int
    {
        return \count($this->productIds);
    }

    public function contains(int $productId): bool
    {
        return \in_array($productId, $this->productIds, true);
    }
}
