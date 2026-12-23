<?php

declare(strict_types=1);

namespace App\Application\Catalog\RetailPricing\UseCases;

use App\Application\Contracts\Catalog\ProductExtraDataRepositoryInterface;
use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use App\Application\Shopwired\PricingUpdate\Results\PriceUpdateResult;
use App\Domain\Catalog\Product\Commands\UpdateRetailPriceCommand;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

final readonly class UpdateProductRetailPricesUseCase
{
    public function __construct(
        private ProductExtraDataRepositoryInterface $extraDataRepo,
        private ShopwiredSyncDispatcherInterface $syncDispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param list<UpdateRetailPriceCommand> $commands
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(IntId $productId, array $commands): PriceUpdateResult
    {
        $this->logger->info('Starting retail price update', [
            'product_id' => $productId->value, 'command_count' => \count($commands),
        ]);

        $count = \count($commands);

        if ($commands === []) {
            return new PriceUpdateResult(total: 0);
        }

        $this->extraDataRepo->upsertRrpBulk($commands);
        $this->syncDispatcher->dispatchReconcileComparePrice($productId);

        $this->logger->info('Retail price update completed', [
            'product_id' => $productId->value, 'succeeded' => $count,
        ]);

        return new PriceUpdateResult(total: $count, succeededSkus: \array_column($commands, 'sku'));
    }
}
