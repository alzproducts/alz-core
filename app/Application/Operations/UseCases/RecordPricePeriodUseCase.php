<?php

declare(strict_types=1);

namespace App\Application\Operations\UseCases;

use App\Application\Contracts\Operations\PricePeriodRepositoryInterface;
use App\Domain\Catalog\Product\ValueObjects\ProductRetailPricing;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Operations\ValueObjects\PriceSnapshot;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

final readonly class RecordPricePeriodUseCase
{
    public function __construct(
        private PricePeriodRepositoryInterface $repo,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseExceptionInterface
     */
    public function execute(Sku $sku, ProductRetailPricing $newPrices, DateTimeImmutable $changedAt): void
    {
        $this->logger->info('Recording price period', ['sku' => $sku->value]);

        $this->repo->recordPriceChange(new PriceSnapshot(
            sku: $sku,
            basePriceGross: $newPrices->basePrice->toGross(),
            salePriceGross: $newPrices->salePrice?->toGross(),
            effectivePriceGross: $newPrices->effectivePrice()->toGross(),
            priceHasTax: $newPrices->taxType()->hasTax(),
            changedAt: $changedAt,
        ));
    }
}
