<?php

declare(strict_types=1);

namespace Tests\Advanced\Sales;

use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\ValueObjects\IntId;
use Override;

/**
 * The product's sale settings row.
 */
final class SavedSettings implements SaleSettingsRepositoryInterface
{
    private ?SaleSettings $settings = null;

    #[Override]
    public function save(IntId $productId, SaleSettings $settings): void
    {
        $this->settings = $settings;
    }

    #[Override]
    public function findByProduct(IntId $productId): ?SaleSettings
    {
        return $this->settings;
    }

    #[Override]
    public function delete(IntId $productId): void
    {
        $this->settings = null;
    }

    public function letADayPass(): void
    {
        $this->settings = $this->settings === null ? null : new SaleSettings(
            saleReason: $this->settings->saleReason,
            saleStartDate: $this->settings->saleStartDate?->modify('-1 day'),
            saleEndDate: $this->settings->saleEndDate?->modify('-1 day'),
        );
    }
}
