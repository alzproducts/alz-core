<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Inventory\Services;

use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Application\Contracts\Linnworks\InventoryUpdateClientInterface;
use App\Application\Contracts\LockManagerInterface;
use App\Application\Inventory\Params\CreateStockItemParams;
use App\Application\Inventory\Services\LinnworksStockItemCreatorService;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Infrastructure\LockAcquisitionException;
use App\Domain\Inventory\ValueObjects\SupplierLinkParams;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\Guid;
use App\Domain\ValueObjects\TaxRate;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(LinnworksStockItemCreatorService::class)]
final class LinnworksStockItemCreatorServiceTest extends TestCase
{
    private InventoryClientInterface&MockInterface $inventoryClient;

    private InventoryUpdateClientInterface&MockInterface $inventoryUpdateClient;

    private LockManagerInterface&MockInterface $lockManager;

    private LoggerInterface&MockInterface $logger;

    private LinnworksStockItemCreatorService $service;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->inventoryClient = Mockery::mock(InventoryClientInterface::class);
        $this->inventoryUpdateClient = Mockery::mock(InventoryUpdateClientInterface::class);
        $this->lockManager = Mockery::mock(LockManagerInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing();

        $this->service = new LinnworksStockItemCreatorService(
            $this->inventoryClient,
            $this->inventoryUpdateClient,
            $this->lockManager,
            $this->logger,
        );
    }

    #[Test]
    public function it_creates_complete_stock_item_successfully(): void
    {
        $params = $this->createParams(imageUrl: 'https://example.com/image.jpg');
        $generatedSku = Sku::fromTrusted('NEW-12345');
        $stockItemId = new Guid('550e8400-e29b-41d4-a716-446655440010');

        $this->lockManager->shouldReceive('withLock')
            ->once()
            ->andReturnUsing(function (string $name, int $timeout, int $hold, callable $callback) use ($generatedSku, $stockItemId): array {
                $this->inventoryClient->shouldReceive('getNewItemNumber')
                    ->once()
                    ->andReturn($generatedSku);

                $this->inventoryUpdateClient->allows('newStockItemId')->andReturn($stockItemId);

                $this->inventoryUpdateClient->shouldReceive('addInventoryItem')
                    ->once()
                    ->withArgs(static fn(Guid $id): bool => $id->equals($stockItemId));

                return $callback();
            });

        $this->inventoryUpdateClient->shouldReceive('createSupplierStat')
            ->once()
            ->withArgs(static fn(Sku|Guid $id, SupplierLinkParams $params) => $id->value === $stockItemId->value && $params->isDefault === true);

        $this->inventoryUpdateClient->shouldReceive('addExtendedProperty')
            ->once()
            ->withArgs(static fn($id, $name, $value) => $name === 'ShopID' && $value === '12345');

        $this->inventoryUpdateClient->shouldReceive('addImage')
            ->once()
            ->withArgs(static fn($id, $url) => $url === 'https://example.com/image.jpg');

        [$sku, $itemId] = $this->service->create($params);

        $this->assertSame('NEW-12345', $sku->value);
        $this->assertSame($stockItemId->value, $itemId->value);
    }

    #[Test]
    public function it_returns_sku_and_stock_item_id_tuple(): void
    {
        $params = $this->createParams();
        $generatedSku = Sku::fromTrusted('SKU-99999');
        $stockItemId = new Guid('550e8400-e29b-41d4-a716-446655440011');

        $this->setupSuccessfulLock($generatedSku, $stockItemId);
        $this->setupSuccessfulCompletion();

        $result = $this->service->create($params);

        $this->assertIsArray($result);
        $this->assertCount(2, $result);
        $this->assertInstanceOf(Sku::class, $result[0]);
        $this->assertInstanceOf(Guid::class, $result[1]);
        $this->assertSame('SKU-99999', $result[0]->value);
        $this->assertSame('550e8400-e29b-41d4-a716-446655440011', $result[1]->value);
    }

    #[Test]
    public function it_skips_image_when_url_is_null(): void
    {
        $params = $this->createParams(imageUrl: null);
        $generatedSku = Sku::fromTrusted('NO-IMAGE-SKU');
        $stockItemId = new Guid('550e8400-e29b-41d4-a716-446655440012');

        $this->setupSuccessfulLock($generatedSku, $stockItemId);

        $this->inventoryUpdateClient->shouldReceive('createSupplierStat')->once();
        $this->inventoryUpdateClient->shouldReceive('addExtendedProperty')->once();
        $this->inventoryUpdateClient->shouldNotReceive('addImage');

        $this->service->create($params);

        $this->assertTrue(true);
    }

    #[Test]
    public function it_throws_when_lock_acquisition_fails(): void
    {
        $params = $this->createParams();

        $this->lockManager->shouldReceive('withLock')
            ->once()
            ->andThrow(new LockAcquisitionException('sku-generation', 30));

        $this->inventoryClient->shouldNotReceive('getNewItemNumber');
        $this->inventoryUpdateClient->shouldNotReceive('addInventoryItem');

        $this->expectException(LockAcquisitionException::class);
        $this->expectExceptionMessage('Failed to acquire lock');

        $this->service->create($params);
    }

    #[Test]
    public function it_propagates_sku_generation_failure(): void
    {
        $params = $this->createParams();

        $this->lockManager->shouldReceive('withLock')
            ->once()
            ->andReturnUsing(function (string $name, int $timeout, int $hold, callable $callback): void {
                $this->inventoryClient->shouldReceive('getNewItemNumber')
                    ->once()
                    ->andThrow(new ExternalServiceUnavailableException('Linnworks'));

                $callback();
            });

        $this->inventoryUpdateClient->shouldNotReceive('deleteInventoryItem');

        $this->expectException(ExternalServiceUnavailableException::class);

        $this->service->create($params);
    }

    #[Test]
    public function it_propagates_item_creation_failure(): void
    {
        $params = $this->createParams();

        $this->lockManager->shouldReceive('withLock')
            ->once()
            ->andReturnUsing(function (string $name, int $timeout, int $hold, callable $callback): void {
                $this->inventoryClient->shouldReceive('getNewItemNumber')
                    ->once()
                    ->andReturn(Sku::fromTrusted('WILL-FAIL'));

                $this->inventoryUpdateClient->allows('newStockItemId')->andReturn(new Guid('550e8400-e29b-41d4-a716-446655440016'));

                $this->inventoryUpdateClient->shouldReceive('addInventoryItem')
                    ->once()
                    ->andThrow(new InvalidApiRequestException('Linnworks', 'Invalid category'));

                $callback();
            });

        $this->inventoryClient->shouldReceive('getStockItemFull')
            ->once()
            ->andThrow(new ResourceNotFoundException('Linnworks', 'StockItem', '550e8400-e29b-41d4-a716-446655440016'));

        $this->logger->shouldNotReceive('critical');

        $this->inventoryUpdateClient->shouldNotReceive('deleteInventoryItem');

        $this->expectException(InvalidApiRequestException::class);

        $this->service->create($params);
    }

    #[Test]
    public function it_logs_critical_when_a_failed_add_cannot_be_checked(): void
    {
        $stockItemId = new Guid('550e8400-e29b-41d4-a716-446655440017');

        $this->lockManager->allows('withLock')
            ->andReturnUsing(static fn(string $name, int $timeout, int $hold, callable $callback): mixed => $callback());

        $this->inventoryClient->allows('getNewItemNumber')->andReturn(Sku::fromTrusted('UNSURE-SKU'));
        $this->inventoryUpdateClient->allows('newStockItemId')->andReturn($stockItemId);

        $addError = new ExternalServiceUnavailableException('Linnworks');
        $this->inventoryUpdateClient->expects('addInventoryItem')->andThrow($addError);
        $this->inventoryClient->expects('getStockItemFull')->andThrow(new ExternalServiceUnavailableException('Linnworks'));

        $this->logger->expects('critical')
            ->withArgs(static fn(string $message, array $context): bool => $context['stock_item_id'] === $stockItemId->value
                && $context['sku'] === 'UNSURE-SKU');

        try {
            $this->service->create($this->createParams());
            self::fail('Expected exception was not thrown');
        } catch (ExternalServiceUnavailableException $e) {
            self::assertSame($addError, $e);
        }
    }

    #[Test]
    public function it_rolls_back_when_supplier_linking_fails(): void
    {
        $params = $this->createParams();
        $generatedSku = Sku::fromTrusted('ROLLBACK-SKU');
        $stockItemId = new Guid('550e8400-e29b-41d4-a716-446655440013');

        $this->setupSuccessfulLock($generatedSku, $stockItemId);

        $this->inventoryUpdateClient->shouldReceive('createSupplierStat')
            ->once()
            ->andThrow(new ResourceNotFoundException('Linnworks', 'Supplier', 'supplier-id'));

        $this->inventoryUpdateClient->shouldReceive('deleteInventoryItem')
            ->once()
            ->with(Mockery::on(static fn($id) => $id->value === $stockItemId->value));

        $this->expectException(ResourceNotFoundException::class);

        $this->service->create($params);
    }

    #[Test]
    public function it_rolls_back_when_extended_property_fails(): void
    {
        $params = $this->createParams();
        $generatedSku = Sku::fromTrusted('EP-FAIL-SKU');
        $stockItemId = new Guid('550e8400-e29b-41d4-a716-446655440014');

        $this->setupSuccessfulLock($generatedSku, $stockItemId);

        $this->inventoryUpdateClient->shouldReceive('createSupplierStat')->once();

        $this->inventoryUpdateClient->shouldReceive('addExtendedProperty')
            ->once()
            ->andThrow(new ExternalServiceUnavailableException('Linnworks'));

        $this->inventoryUpdateClient->shouldReceive('deleteInventoryItem')
            ->once()
            ->with(Mockery::on(static fn($id) => $id->value === $stockItemId->value));

        $this->expectException(ExternalServiceUnavailableException::class);

        $this->service->create($params);
    }

    #[Test]
    public function it_logs_critical_when_rollback_fails(): void
    {
        $params = $this->createParams();
        $generatedSku = Sku::fromTrusted('ORPHAN-SKU');
        $stockItemId = new Guid('550e8400-e29b-41d4-a716-446655440015');

        $this->setupSuccessfulLock($generatedSku, $stockItemId);

        $this->inventoryUpdateClient->shouldReceive('createSupplierStat')
            ->once()
            ->andThrow(new ResourceNotFoundException('Linnworks', 'Supplier', 'bad-supplier'));

        $this->inventoryUpdateClient->shouldReceive('deleteInventoryItem')
            ->once()
            ->andThrow(new ExternalServiceUnavailableException('Linnworks'));

        $this->logger->shouldReceive('critical')
            ->once()
            ->with(
                'Failed to rollback Linnworks item - manual cleanup required',
                Mockery::on(static fn($ctx) => $ctx['stock_item_id'] === '550e8400-e29b-41d4-a716-446655440015'),
            );

        $this->expectException(ResourceNotFoundException::class);

        $this->service->create($params);
    }

    private function createParams(?string $imageUrl = null): CreateStockItemParams
    {
        return new CreateStockItemParams(
            categoryId: new Guid('550e8400-e29b-41d4-a716-446655440001'),
            title: 'Test Product - Large Blue',
            retailPrice: Money::inclusive(29.99),
            taxRate: TaxRate::standard(),
            supplierId: new Guid('550e8400-e29b-41d4-a716-446655440002'),
            purchasePrice: Money::exclusive(15.00),
            barcode: null,
            mpn: 'MPN-123',
            supplierCode: 'SUP-CODE',
            extendedProperties: ['ShopID' => '12345'],
            imageUrl: $imageUrl,
        );
    }

    private function setupSuccessfulLock(Sku $sku, Guid $stockItemId): void
    {
        $this->lockManager->shouldReceive('withLock')
            ->once()
            ->andReturnUsing(function (string $name, int $timeout, int $hold, callable $callback) use ($sku, $stockItemId): array {
                $this->inventoryClient->shouldReceive('getNewItemNumber')
                    ->once()
                    ->andReturn($sku);

                $this->inventoryUpdateClient->allows('newStockItemId')->andReturn($stockItemId);

                $this->inventoryUpdateClient->shouldReceive('addInventoryItem')
                    ->once()
                    ->withArgs(static fn(Guid $id): bool => $id->equals($stockItemId));

                return $callback();
            });
    }

    private function setupSuccessfulCompletion(): void
    {
        $this->inventoryUpdateClient->shouldReceive('createSupplierStat')->once();
        $this->inventoryUpdateClient->shouldReceive('addExtendedProperty')->once();
    }
}
