<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Inventory\Services;

use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Application\Contracts\LockManagerInterface;
use App\Application\Contracts\Shopwired\BasicProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Inventory\Params\CreateStockItemParams;
use App\Application\Inventory\Services\GenerateStockItemFromVariationService;
use App\Application\Inventory\Services\LinnworksStockItemCreatorService;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Commands\UpdateBasicProductCommand;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Inventory\ValueObjects\Dimensions;
use App\Domain\Inventory\ValueObjects\StockItemFull;
use App\Domain\Inventory\ValueObjects\Weight;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\Guid;
use App\Domain\ValueObjects\TaxRate;
use App\Infrastructure\Linnworks\Clients\InventoryUpdateClient;
use App\Infrastructure\Linnworks\LinnworksConfig;
use App\Infrastructure\Linnworks\LinnworksErrorHandler;
use App\Infrastructure\Linnworks\LinnworksHttpTransport;
use App\Infrastructure\Linnworks\LinnworksSession;
use App\Infrastructure\Linnworks\LinnworksSessionManager;
use App\Infrastructure\Support\TransientLogThrottle;
use Closure;
use DateTimeImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tests\TestCase;
use Throwable;

#[CoversNothing]
#[Group('bypass-finals')]
final class NewVariantSkuUnclearAnswerTest extends TestCase
{
    private const string NEW_SKU = '1009001';

    private const int VARIATION_ID = 55;

    private const int PRODUCT_ID = 12;

    /** @var array<string, string> stock item id => SKU, as Linnworks holds them */
    private array $linnworksItems = [];

    private ?string $shopwiredSku = null;

    private bool $linnworksLosesTheAddAnswer = false;

    private bool $shopwiredSavesTheSku = true;

    private ?Throwable $shopwiredUpdateError = null;

    private ?Throwable $shopwiredReadError = null;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        Http::preventStrayRequests();
        Http::fake(fn(Request $request) => $this->answerAsLinnworks($request));
    }

    #[Test]
    public function a_sku_shopwired_took_before_timing_out_still_has_its_linnworks_item(): void
    {
        $this->shopwiredUpdateError = new ExternalServiceUnavailableException('ShopWired');

        $generated = $this->generateSku();

        self::assertSame(self::NEW_SKU, $this->shopwiredSku);
        self::assertContains(self::NEW_SKU, $this->linnworksItems, 'ShopWired sells a SKU that Linnworks no longer has');
        self::assertSame(self::NEW_SKU, $generated?->value);
    }

    #[Test]
    public function a_sku_shopwired_did_not_save_before_timing_out_leaves_no_linnworks_item(): void
    {
        $this->shopwiredUpdateError = new ExternalServiceUnavailableException('ShopWired');
        $this->shopwiredSavesTheSku = false;

        self::assertNull($this->generateSku());
        self::assertSame([], $this->linnworksItems);
    }

    #[Test]
    public function a_sku_shopwired_refused_leaves_no_linnworks_item(): void
    {
        $this->shopwiredUpdateError = new InvalidApiRequestException('ShopWired', 'SKU already exists');
        $this->shopwiredSavesTheSku = false;

        self::assertNull($this->generateSku());
        self::assertSame([], $this->linnworksItems);
    }

    #[Test]
    public function an_unconfirmed_sku_keeps_its_linnworks_item_and_is_logged(): void
    {
        $this->shopwiredUpdateError = new ExternalServiceUnavailableException('ShopWired');
        $this->shopwiredReadError = new ExternalServiceUnavailableException('ShopWired');

        $logger = Mockery::mock(LoggerInterface::class);
        $logger->expects('critical')
            ->withArgs(static fn(string $message, array $context): bool => $context['variation_id'] === self::VARIATION_ID);

        self::assertNull($this->generateSku($logger));
        self::assertSame([self::NEW_SKU], \array_values($this->linnworksItems));
    }

    #[Test]
    public function an_item_linnworks_added_before_timing_out_is_kept_in_use_or_removed(): void
    {
        $this->linnworksLosesTheAddAnswer = true;

        $this->generateSku();

        self::assertSame(
            $this->shopwiredSku === null ? [] : [$this->shopwiredSku],
            \array_values($this->linnworksItems),
            'Linnworks holds an item that no ShopWired variation uses',
        );
        self::assertSame(self::NEW_SKU, $this->shopwiredSku);
    }

    private function generateSku(LoggerInterface $logger = new NullLogger()): ?Sku
    {
        $inventoryClient = Mockery::mock(InventoryClientInterface::class);
        $inventoryClient->allows('getNewItemNumber')->andReturn(Sku::fromTrusted(self::NEW_SKU));
        $inventoryClient->allows('resolveStockItemId')->andReturnUsing(static fn(Guid $id): Guid => $id);
        $inventoryClient->allows('getStockItemFull')->andReturnUsing($this->readFromLinnworks(...));

        $lockManager = Mockery::mock(LockManagerInterface::class);
        $lockManager->allows('withLock')->andReturnUsing(static fn(string $name, int $wait, int $hold, Closure $callback): mixed => $callback());

        $updateClient = new InventoryUpdateClient($this->linnworksTransport(), $inventoryClient);

        $service = new GenerateStockItemFromVariationService(
            new LinnworksStockItemCreatorService($inventoryClient, $updateClient, $lockManager, new NullLogger()),
            $updateClient,
            $this->shopwired(),
            $this->shopwiredReader(),
            $logger,
        );

        try {
            return $service->generate(self::params(), self::variation(null));
        } catch (AbstractApiException) {
            return null;
        }
    }

    private function answerAsLinnworks(Request $request): mixed
    {
        if (\str_ends_with($request->url(), '/AddInventoryItem')) {
            $item = \json_decode((string) $request->data()['inventoryItem'], true, flags: JSON_THROW_ON_ERROR);

            if (\in_array($item['ItemNumber'], $this->linnworksItems, true)) {
                return Http::response(['Message' => 'Item number already exists'], 400);
            }

            $this->linnworksItems[$item['StockItemId']] = $item['ItemNumber'];

            if ($this->linnworksLosesTheAddAnswer) {
                throw new ConnectionException('cURL error 28: Operation timed out');
            }
        }

        if (\str_ends_with($request->url(), '/DeleteInventoryItems')) {
            foreach (\array_keys($this->linnworksItems) as $id) {
                if (\str_contains(\json_encode($request->data(), JSON_THROW_ON_ERROR), $id)) {
                    unset($this->linnworksItems[$id]);
                }
            }
        }

        return Http::response(null, 204);
    }

    private function shopwired(): BasicProductUpdateClientInterface&MockInterface
    {
        $client = Mockery::mock(BasicProductUpdateClientInterface::class);
        $client->allows('update')->andReturnUsing(function (UpdateBasicProductCommand $command): void {
            if ($this->shopwiredSavesTheSku) {
                $this->shopwiredSku = $command->newSku?->value;
            }

            if ($this->shopwiredUpdateError !== null) {
                throw $this->shopwiredUpdateError;
            }
        });

        return $client;
    }

    private function shopwiredReader(): ProductClientInterface&MockInterface
    {
        $client = Mockery::mock(ProductClientInterface::class);
        $client->allows('getProductById')->with(self::PRODUCT_ID, false)->andReturnUsing(
            fn(): Product => $this->shopwiredReadError === null
                ? self::product([self::variation($this->shopwiredSku)])
                : throw $this->shopwiredReadError,
        );

        return $client;
    }

    private function readFromLinnworks(Guid $id): StockItemFull
    {
        return new StockItemFull(
            stockItemId: $id->value,
            sku: $this->linnworksItems[$id->value] ?? throw new ResourceNotFoundException('Linnworks', 'StockItem', $id->value),
            title: 'Fire exit sign - Large',
            barcode: '',
            quantity: 0,
            available: 0,
            inOrder: 0,
            due: 0,
            minimumLevel: 0,
            jit: false,
            purchasePrice: 0.0,
            retailPrice: 49.99,
            taxRate: null,
            weight: Weight::zero(),
            dimensions: Dimensions::zero(),
            isComposite: false,
            categoryId: '550e8400-e29b-41d4-a716-446655440001',
            categoryName: 'Signs',
        );
    }

    private static function variation(?string $sku): ProductVariation
    {
        return new ProductVariation(
            id: self::VARIATION_ID,
            productExternalId: self::PRODUCT_ID,
            sku: $sku,
            priceOverride: null,
            costPrice: null,
            salePrice: null,
            stock: 0,
            weight: null,
            gtin: null,
            mpn: null,
            imageIndex: null,
        );
    }

    /** @param list<ProductVariation> $variations */
    private static function product(array $variations): Product
    {
        return new Product(
            id: self::PRODUCT_ID,
            sku: null,
            gtin: null,
            title: 'Fire exit sign',
            description: null,
            slug: 'fire-exit-sign',
            url: 'https://example.com/fire-exit-sign',
            price: 49.99,
            costPrice: null,
            salePrice: null,
            comparePrice: null,
            stock: 0,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            weight: null,
            metaTitle: null,
            metaDescription: null,
            categoryIds: [],
            variations: $variations,
            images: [],
            rawCustomFields: [],
            customFields: CustomFieldValueList::empty(),
            rawFilters: [],
            filters: [],
            sortOrder: null,
            createdAt: new DateTimeImmutable(),
            updatedAt: new DateTimeImmutable(),
        );
    }

    private function linnworksTransport(): LinnworksHttpTransport
    {
        $sessionManager = Mockery::mock(LinnworksSessionManager::class);
        $sessionManager->allows('getSession')->andReturn(new LinnworksSession('token', 'https://eu-ext.linnworks.net', new DateTimeImmutable('+1 hour')));

        return new LinnworksHttpTransport(
            new LinnworksConfig('app-id', 'app-secret', 'install-token'),
            $sessionManager,
            new LinnworksErrorHandler($this->app->make(TransientLogThrottle::class)),
        );
    }

    private static function params(): CreateStockItemParams
    {
        return new CreateStockItemParams(
            categoryId: new Guid('550e8400-e29b-41d4-a716-446655440001'),
            title: 'Fire exit sign - Large',
            retailPrice: Money::inclusive(49.99),
            taxRate: TaxRate::standard(),
            supplierId: null,
            purchasePrice: null,
            barcode: null,
            mpn: null,
            supplierCode: null,
            extendedProperties: [],
            imageUrl: null,
        );
    }
}
