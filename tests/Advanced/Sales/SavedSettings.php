<?php

declare(strict_types=1);

namespace Tests\Advanced\Sales;

use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Override;

/**
 * The product's sale settings row.
 */
final class SavedSettings implements SaleSettingsRepositoryInterface
{
    private ?SaleSettings $settings = null;

    private int $daysSinceSaved = 0;

    #[Override]
    public function save(IntId $productId, SaleSettings $settings): void
    {
        $this->settings = $settings;
        $this->daysSinceSaved = 0;
    }

    #[Override]
    public function findByProduct(IntId $productId): ?SaleSettings
    {
        return $this->settings;
    }

    #[Override]
    public function deleteUnlessSavedAfter(IntId $productId, DateTimeImmutable $time): void
    {
        $this->settings = null;
    }

    #[Override]
    public function deleteUnlessSaleStarting(IntId $productId): void
    {
        if ($this->isLeftFromAnEarlierDay()) {
            $this->settings = null;
        }
    }

    public function isMissing(): bool
    {
        return $this->settings === null;
    }

    /**
     * A row saved within the last 24 hours can belong to a sale whose price is still on its way.
     */
    public function isLeftFromAnEarlierDay(): bool
    {
        return $this->settings !== null && $this->daysSinceSaved > 0;
    }

    public function letADayPass(): void
    {
        $this->daysSinceSaved++;
        $this->settings = $this->settings === null ? null : new SaleSettings(
            saleReason: $this->settings->saleReason,
            saleStartDate: $this->settings->saleStartDate?->modify('-1 day'),
            saleEndDate: $this->settings->saleEndDate?->modify('-1 day'),
        );
    }
}
