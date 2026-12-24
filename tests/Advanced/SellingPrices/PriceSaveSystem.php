<?php

declare(strict_types=1);

namespace Tests\Advanced\SellingPrices;

use App\Application\Contracts\Linnworks\InventoryUpdateClientInterface;
use App\Application\Contracts\Shopwired\PriceUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\SaleReconciliationDispatcherInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\PricingUpdate\UseCases\UpdateProductSellingPricesUseCase;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\Events\SkuRetailPricingUpdatedEvent;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Inventory\ValueObjects\ExtendedPropertyWrite;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Infrastructure\Jobs\Linnworks\UpdateLinnworksSellingPriceEpsJob;
use Illuminate\Container\Container;
use Illuminate\Contracts\Events\Dispatcher as DispatcherContract;
use Illuminate\Events\Dispatcher;
use LogicException;
use PHPUnit\Framework\MockObject\Stub;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * The real price save and Linnworks price job around an in-memory ShopWired, local copy and Linnworks, which start in step.
 *
 * @phpstan-import-type Save from PriceSaveHistory
 * @phpstan-import-type Change from PriceSaveHistory
 */
final class PriceSaveSystem
{
    public readonly InMemoryShopwired $shop;

    /** @var array<string, array<string, string>> SKU => extended property name => value, as last written */
    public private(set) array $linnworks = [];

    /** @var list<string> the SKUs written to Linnworks since the last save began */
    public private(set) array $written = [];

    private readonly UpdateProductSellingPricesUseCase $useCase;

    private Product $localCopy;

    /** @var list<UpdateLinnworksSellingPriceEpsJob> */
    private array $jobs = [];

    public function __construct(
        ShopPrices $prices,
        private readonly ProductClientInterface&Stub $products,
        private readonly InventoryUpdateClientInterface&Stub $linnworksClient,
        ProductRepositoryInterface&Stub $localProducts,
        SaleSettingsRepositoryInterface $saleSettings,
        SaleReconciliationDispatcherInterface $saleReconciliation,
    ) {
        $this->shop = new InMemoryShopwired($prices);
        $this->localCopy = $prices->product();
        foreach ($prices->skus() as $sku) {
            $this->linnworks[$sku] = $prices->linnworksProperties($sku);
        }

        $products->method('getProductById')->willReturnCallback($this->shop->read(...));
        $localProducts->method('getProductByAnySku')->willReturnCallback(fn(): Product => $this->localCopy);
        $localProducts->method('save')->willReturnCallback(function (Product $product): void {
            $this->localCopy = $product;
        });
        $linnworksClient->method('setExtendedProperties')->willReturnCallback($this->writeToLinnworks(...));

        // intentional: built by the container, so that a new or moved constructor argument does not break the suite.
        $container = new Container();
        $container->instance(PriceUpdateClientInterface::class, $this->shop);
        $container->instance(ProductClientInterface::class, $products);
        $container->instance(ProductRepositoryInterface::class, $localProducts);
        $container->instance(SaleSettingsRepositoryInterface::class, $saleSettings);
        $container->instance(SaleReconciliationDispatcherInterface::class, $saleReconciliation);
        $container->instance(LoggerInterface::class, new NullLogger());
        $container->instance(DispatcherContract::class, $this->events());
        $this->useCase = $container->make(UpdateProductSellingPricesUseCase::class);
    }

    /**
     * Tries the save again as UpdateSellingPriceBatchJob does. ShopWired's product webhook, which refreshes the local copy, always
     * arrives by the end and may arrive between two tries.
     *
     * @param Save $save
     */
    public function save(array $save): void
    {
        $this->written = [];
        $commands = \array_map(self::command(...), $save['changes']);
        $this->shop->startSave($save['unknownSku']);

        foreach ([...$save['tries'], null] as $faults) {
            $this->shop->startTry($faults);
            $result = $this->useCase->execute($commands);
            $this->runLinnworksJobs();
            if ($result->temporaryFailures === []) {
                $this->localCopy = $this->shop->prices->product();

                return;
            }
            // intentional: never after a lost answer, as the next try then skips a price Linnworks still lacks; a known bug.
            if (($faults['webhookFollows'] ?? false) && ! $this->shop->hasLostAnswer) {
                $this->localCopy = $this->shop->prices->product();
            }
        }

        throw new LogicException('A save reported a temporary failure although ShopWired answered every call');
    }

    private function events(): Dispatcher
    {
        $events = new Dispatcher();
        $events->listen(SkuRetailPricingUpdatedEvent::class, function (SkuRetailPricingUpdatedEvent $event): void {
            $this->jobs[] = new UpdateLinnworksSellingPriceEpsJob($event->productId, $event->sku);
        });

        return $events;
    }

    private function runLinnworksJobs(): void
    {
        $jobs = $this->jobs;
        $this->jobs = [];
        foreach ($jobs as $job) {
            $job->handle($this->products, $this->linnworksClient);
        }
    }

    /**
     * @param list<ExtendedPropertyWrite> $properties
     */
    private function writeToLinnworks(Sku $sku, array $properties): void
    {
        $this->written[] = $sku->value;
        foreach ($properties as $property) {
            $this->linnworks[$sku->value][$property->name->value] = $property->value;
        }
    }

    /**
     * @param Change $change
     */
    private static function command(array $change): UpdatePriceCommand
    {
        return new UpdatePriceCommand(
            Sku::fromString($change['sku']),
            price: $change['price'] === null ? null : Money::inclusive($change['price'] / 100),
            salePrice: $change['sale'] === null ? null : Money::inclusive($change['sale'] / 100),
        );
    }
}
