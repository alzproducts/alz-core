<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

/**
 * What to write so that a product's sale category, sale fields and saved settings agree with its price.
 */
final readonly class SaleStateCorrection
{
    /**
     * @param list<int>|null            $categoryIds     the product's whole new category list, or null to leave it alone
     * @param array<string, string|int> $customFields    only the sale fields whose value is wrong
     * @param SaleSettings|null         $missingSettings the settings to save for a sale that has none
     * @param bool                      $hasSettingsLeft whether settings are saved for a product that is not on sale
     */
    public function __construct(
        public ?array $categoryIds,
        public array $customFields,
        public ?SaleSettings $missingSettings,
        public bool $hasSettingsLeft,
    ) {}

    public function isEmpty(): bool
    {
        return $this->categoryIds === null
            && $this->customFields === []
            && $this->missingSettings === null
            && ! $this->hasSettingsLeft;
    }
}
