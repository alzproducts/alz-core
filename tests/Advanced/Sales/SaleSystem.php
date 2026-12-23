<?php

declare(strict_types=1);

namespace Tests\Advanced\Sales;

use App\Application\Contracts\Shopwired\PriceUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductFieldUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\SaleReconciliationDispatcherInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\PricingUpdate\UseCases\UpdateProductSellingPricesUseCase;
use App\Application\Shopwired\SaleManagement\Resolvers\ProductSaleStateResolver;
use App\Application\Shopwired\SaleManagement\UseCases\AddProductToSaleUseCase;
use App\Application\Shopwired\SaleManagement\UseCases\CheckExpiredSalesUseCase;
use App\Application\Shopwired\SaleManagement\UseCases\ReconcileBulkSaleStateUseCase;
use App\Application\Shopwired\SaleManagement\UseCases\ReconcileProductSaleStateUseCase;
use App\Application\Shopwired\SaleManagement\UseCases\RemoveProductFromSaleUseCase;
use App\Application\Shopwired\Services\ProductSyncService;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\Exceptions\SaleAppliedWithoutSettingsException;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\TransientApiFailure;
use App\Domain\ValueObjects\IntId;
use Illuminate\Container\Container;
use Illuminate\Contracts\Events\Dispatcher as DispatcherContract;
use Illuminate\Events\Dispatcher;
use LogicException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * The real sale use cases around an in-memory ShopWired, local copy, settings row and job queue.
 */
final readonly class SaleSystem
{
    public const int SALE_CATEGORY = 900;

    private const int MOST_JOBS_TO_EMPTY_THE_QUEUE = 1000;

    public ShopwiredShop $shop;

    public LocalCopy $localCopy;

    private SavedSettings $settings;

    private JobQueue $queue;

    private Container $container;

    private IntId $productId;

    public function __construct(ProductState $product)
    {
        $this->shop = new ShopwiredShop($product);
        $this->localCopy = new LocalCopy($product);
        $this->settings = new SavedSettings();
        $this->queue = new JobQueue();
        $this->productId = IntId::from(ProductShapes::PRODUCT_ID);
        $this->container = $this->wire();
    }

    /**
     * @param non-empty-list<UpdatePriceCommand> $commands
     */
    public function savePrices(array $commands, ?SaleSettings $settings = null): void
    {
        $result = $this->container->make(UpdateProductSellingPricesUseCase::class)->execute($commands, $settings);

        if ($result->hasFailures() && ! $this->shop->hasFailed) {
            throw new LogicException('A valid price change was refused: ' . \implode(', ', \array_column($result->permanentFailures, 'error')));
        }
    }

    public function checkExpiredSales(): void
    {
        $this->container->make(CheckExpiredSalesUseCase::class)->execute();
    }

    public function refreshLocalCopy(): void
    {
        $this->container->make(ProductSyncService::class)->refreshById($this->productId->value);
    }

    public function runQueuedJob(int $place): void
    {
        $queued = $this->queue->take($place);
        if ($queued === null) {
            return;
        }

        try {
            $this->run($queued->job);
        } catch (ExternalServiceUnavailableException|SaleAppliedWithoutSettingsException $failure) {
            if ($failure instanceof TransientApiFailure && ! $this->shop->refusesEveryTry()) {
                $this->queue->retry($queued);
            } else {
                $this->queue->lose();
            }
        }
    }

    /**
     * ShopWired works again, every job runs and the local copy catches up. Only what no queued job can put right is left to the hourly clean-up.
     */
    public function settle(): void
    {
        $this->shop->recover();
        $this->emptyQueue();
        $this->refreshLocalCopy();

        if ($this->shop->hasLostPriceReply || $this->queue->hasLostJob) {
            $this->container->make(ReconcileBulkSaleStateUseCase::class)->execute();
            $this->emptyQueue();
            $this->refreshLocalCopy();
            $this->shop->forgetLostPriceReply();
            $this->queue->forgetLostJobs();
        }
    }

    /**
     * The use cases read the real clock, so a day passes by moving every stored date a day back.
     */
    public function letADayPass(): void
    {
        $this->settle();
        $this->shop->letADayPass();
        $this->localCopy->letADayPass();
        $this->settings->letADayPass();
    }

    private function emptyQueue(): void
    {
        for ($ran = 0; ! $this->queue->isEmpty(); $ran++) {
            if ($ran === self::MOST_JOBS_TO_EMPTY_THE_QUEUE) {
                throw new LogicException('The sale jobs keep queueing each other');
            }

            $this->runQueuedJob(0);
        }
    }

    /**
     * @throws ExternalServiceUnavailableException
     * @throws SaleAppliedWithoutSettingsException
     */
    private function run(SaleJob $job): void
    {
        // intentional: the Skip::when middleware of the production add and remove jobs.
        $isOnSale = $this->localCopy->product->onSaleSkus() !== [];

        if ($job === SaleJob::Reconcile) {
            $this->container->make(ReconcileProductSaleStateUseCase::class)->execute($this->productId);
        } elseif ($job === SaleJob::AddToSale && $isOnSale) {
            $this->container->make(AddProductToSaleUseCase::class)->execute($this->productId);
        } elseif ($job === SaleJob::RemoveFromSale && ! $isOnSale) {
            $this->container->make(RemoveProductFromSaleUseCase::class)->execute($this->productId);
        }
    }

    private function wire(): Container
    {
        $container = new Container();
        $container->instance(PriceUpdateClientInterface::class, $this->shop);
        $container->instance(ProductClientInterface::class, $this->shop);
        $container->instance(ProductFieldUpdateClientInterface::class, $this->shop);
        $container->instance(ProductUpdateClientInterface::class, $this->shop);
        $container->instance(ProductRepositoryInterface::class, $this->localCopy);
        $container->instance(SaleSettingsRepositoryInterface::class, $this->settings);
        $container->instance(SaleReconciliationDispatcherInterface::class, $this->queue);
        $container->instance(DispatcherContract::class, new Dispatcher($container));
        $container->instance(LoggerInterface::class, new NullLogger());
        $container->when([
            AddProductToSaleUseCase::class,
            RemoveProductFromSaleUseCase::class,
            ReconcileProductSaleStateUseCase::class,
            ReconcileBulkSaleStateUseCase::class,
            ProductSaleStateResolver::class,
        ])->needs('$saleCategoryId')->give(static fn(): int => self::SALE_CATEGORY);

        return $container;
    }
}
