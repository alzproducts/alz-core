<?php

declare(strict_types=1);

namespace App\Application\Shopwired\BulkSellingPriceUpdate;

use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\SellingPriceUpdateDispatcherInterface;
use App\Application\Shopwired\BulkSellingPriceUpdate\Results\BulkSellingPriceDispatchResult;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\Transformers\ProductRetailPricingTransformer;
use App\Domain\Catalog\Product\ValueObjects\EarlierPrices;
use App\Domain\Catalog\Product\ValueObjects\ProductRetailPricing;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

final readonly class DispatchBulkSellingPriceJobsUseCase
{
    public function __construct(
        private ProductRepositoryInterface $productRepo,
        private SellingPriceUpdateDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param non-empty-list<UpdatePriceCommand> $commands
     *
     * @throws ValidationFailedException
     * @throws DatabaseExceptionInterface
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    public function execute(array $commands): BulkSellingPriceDispatchResult
    {
        $this->logger->info('Dispatching bulk selling price update jobs', [
            'sku_count' => \count($commands),
        ]);

        $result = $this->dispatchJobs($this->groupByProduct($commands), \count($commands));

        $this->logger->info('Bulk selling price update jobs dispatched', [
            'product_count' => $result->productCount,
            'sku_count' => $result->skuCount,
            'jobs_dispatched' => $result->jobsDispatched,
        ]);

        return $result;
    }

    /**
     * @param array<int, non-empty-list<UpdatePriceCommand>> $grouped
     * @param int<0, max> $skuCount
     *
     * @throws DatabaseExceptionInterface
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    private function dispatchJobs(array $grouped, int $skuCount): BulkSellingPriceDispatchResult
    {
        $batches = [];
        foreach ($grouped as $id => $productCommands) {
            $productId = IntId::from($id);
            $batches[] = [$productId, $productCommands, $this->currentPrices($productId)];
        }

        foreach ($batches as [$productId, $productCommands, $earlierPrices]) {
            $this->dispatcher->dispatchSellingPriceBatch($productId, $productCommands, $earlierPrices);
        }

        return new BulkSellingPriceDispatchResult(
            productCount: \count($grouped),
            skuCount: $skuCount,
            jobsDispatched: \count($grouped),
        );
    }

    /**
     * @throws DatabaseExceptionInterface
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    private function currentPrices(IntId $productId): EarlierPrices
    {
        return new EarlierPrices(\array_map(
            static fn(ProductRetailPricing $pricing): Money => $pricing->basePrice,
            ProductRetailPricingTransformer::fromProduct($this->productRepo->getProduct($productId)),
        ));
    }

    /**
     * @param non-empty-list<UpdatePriceCommand> $commands
     *
     * @return array<int, non-empty-list<UpdatePriceCommand>>
     *
     * @throws ValidationFailedException
     * @throws DatabaseExceptionInterface
     */
    private function groupByProduct(array $commands): array
    {
        $productIdBySku = $this->buildSkuToProductMap();

        $grouped = [];
        $unresolved = [];
        foreach ($commands as $command) {
            $productId = $productIdBySku[$command->sku->value] ?? null;
            if ($productId === null) {
                $unresolved[] = $command->sku->value;

                continue;
            }
            $grouped[$productId][] = $command;
        }

        $this->rejectUnresolvedSkus($unresolved);

        return $grouped;
    }

    /**
     * @param list<string> $unresolved
     *
     * @throws ValidationFailedException
     */
    private function rejectUnresolvedSkus(array $unresolved): void
    {
        if ($unresolved !== []) {
            throw new ValidationFailedException(
                'CSV contains SKUs that do not resolve to any local product',
                ['unresolved_skus' => $unresolved],
            );
        }
    }

    /**
     * @return array<string, int>
     *
     * @throws DatabaseExceptionInterface
     */
    private function buildSkuToProductMap(): array
    {
        $bySku = [];
        foreach ($this->productRepo->getSkusGroupedByProductId() as $productId => $skus) {
            foreach ($skus as $sku) {
                $bySku[$sku] = $productId;
            }
        }

        return $bySku;
    }
}
