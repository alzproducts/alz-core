<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\Enums\CustomLabelField;
use App\Domain\Catalog\Product\Contracts\ShopwiredFilterValueInterface;
use App\Domain\ValueObjects\IntId;
use BackedEnum;

interface CatalogSyncDispatcherInterface
{
    public function dispatchLabelUpdate(IntId $productId, CustomLabelField $field, ?string $value): void;

    /**
     * @param list<ShopwiredFilterValueInterface&BackedEnum>|null $values
     */
    public function dispatchFilterUpdate(IntId $productId, int $optionNo, ?array $values): void;

    public function dispatchSortOrderUpdate(IntId $productId, int $sortOrder): void;
}
