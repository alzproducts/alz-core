<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Linnworks\UseCases;

use App\Application\Contracts\Linnworks\PurchaseDashboardsClientInterface;
use App\Application\Contracts\Linnworks\PurchaseOrderSyncRepositoryInterface;
use App\Application\Linnworks\Results\PurchaseOrderSyncTotalsResult;
use App\Application\Linnworks\UseCases\SyncPurchaseOrderCoreUseCase;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Linnworks\Enums\PurchaseOrderStatus;
use App\Domain\Linnworks\ValueObjects\PurchaseOrderCore;
use App\Domain\Linnworks\ValueObjects\PurchaseOrderHeader;
use App\Domain\Linnworks\ValueObjects\PurchaseOrderItem;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\Guid;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(SyncPurchaseOrderCoreUseCase::class)]
#[CoversClass(PurchaseOrderSyncTotalsResult::class)]
final class SyncPurchaseOrderCoreUseCaseTest extends TestCase
{
    private PurchaseDashboardsClientInterface&MockInterface $client;

    private PurchaseOrderSyncRepositoryInterface&MockInterface $repository;

    private LoggerInterface&MockInterface $logger;

    private SyncPurchaseOrderCoreUseCase $useCase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Mockery::mock(PurchaseDashboardsClientInterface::class);
        $this->repository = Mockery::mock(PurchaseOrderSyncRepositoryInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class);
        $this->logger->shouldReceive('info')->byDefault();

        $this->useCase = new SyncPurchaseOrderCoreUseCase($this->client, $this->repository, $this->logger);
    }

    #[Test]
    public function execute_returns_empty_result_without_fetching_when_no_ids(): void
    {
        $this->client->shouldNotReceive('getPurchaseOrderHeadersBatch');
        $this->client->shouldNotReceive('getPurchaseOrderItemsBatch');
        $this->repository->shouldNotReceive('saveCoresBatch');
        $this->logger->shouldReceive('info')->once()->with('Purchase order core sync starting', ['total_ids' => 0]);
        $this->logger->shouldReceive('info')->once()->with('Purchase order core sync skipped: no IDs provided');

        $result = $this->useCase->execute([]);

        $this->assertTrue($result->isEmpty());
        $this->assertSame(0, $result->fetched);
        $this->assertSame(0, $result->saved);
        $this->assertSame(0, $result->failed);
    }

    #[Test]
    public function execute_fetches_headers_and_items_then_saves_assembled_cores_in_one_batch(): void
    {
        [$first, $second] = self::guids(2);
        $firstHeader = self::header($first);
        $secondHeader = self::header($second);
        $firstItems = [self::item(1), self::item(2)];
        $secondItems = [self::item(3)];

        $this->client->shouldReceive('getPurchaseOrderHeadersBatch')
            ->once()
            ->with([$first, $second])
            ->andReturn([
                $first->value => ['header' => $firstHeader, 'noteCount' => 4],
                $second->value => ['header' => $secondHeader, 'noteCount' => 0],
            ]);
        $this->client->shouldReceive('getPurchaseOrderItemsBatch')
            ->once()
            ->with([$first, $second])
            ->andReturn([
                $first->value => $firstItems,
                $second->value => $secondItems,
            ]);

        $saved = null;
        $this->repository->shouldReceive('saveCoresBatch')
            ->once()
            ->with(Mockery::on(static function (array $cores) use (&$saved): bool {
                $saved = $cores;

                return true;
            }));

        $this->logger->shouldReceive('info')->once()->with('Purchase order core sync starting', ['total_ids' => 2]);
        $this->logger->shouldReceive('info')->once()->with('Purchase order core sync fetched batch data', [
            'headers' => 2,
            'item_groups' => 2,
        ]);
        $this->logger->shouldReceive('info')->once()->with('Purchase order core sync completed', [
            'total_ids' => 2,
            'fetched' => 2,
            'saved' => 2,
            'failed' => 0,
        ]);

        $result = $this->useCase->execute([$first, $second]);

        $this->assertSame(2, $result->fetched);
        $this->assertSame(2, $result->saved);
        $this->assertSame(0, $result->failed);
        $this->assertSame([], $result->failedReferences);
        $this->assertTrue($result->allSaved());

        $this->assertIsArray($saved);
        $this->assertCount(2, $saved);
        $this->assertContainsOnlyInstancesOf(PurchaseOrderCore::class, $saved);
        $this->assertSame($firstHeader, $saved[0]->header);
        $this->assertSame(4, $saved[0]->noteCount);
        $this->assertSame($firstItems, $saved[0]->items);
        $this->assertSame($secondHeader, $saved[1]->header);
        $this->assertSame(0, $saved[1]->noteCount);
        $this->assertSame($secondItems, $saved[1]->items);
    }

    #[Test]
    public function execute_assigns_empty_items_to_a_purchase_order_without_item_group(): void
    {
        [$withItems, $withoutItems] = self::guids(2);
        $item = self::item(1);

        $this->client->shouldReceive('getPurchaseOrderHeadersBatch')->once()->andReturn([
            $withItems->value => ['header' => self::header($withItems), 'noteCount' => 1],
            $withoutItems->value => ['header' => self::header($withoutItems), 'noteCount' => 2],
        ]);
        $this->client->shouldReceive('getPurchaseOrderItemsBatch')->once()->andReturn([
            $withItems->value => [$item],
        ]);

        $saved = null;
        $this->repository->shouldReceive('saveCoresBatch')
            ->once()
            ->with(Mockery::on(static function (array $cores) use (&$saved): bool {
                $saved = $cores;

                return true;
            }));
        $this->logger->shouldReceive('info')->once()->with('Purchase order core sync fetched batch data', [
            'headers' => 2,
            'item_groups' => 1,
        ]);

        $result = $this->useCase->execute([$withItems, $withoutItems]);

        $this->assertSame(2, $result->saved);
        $this->assertIsArray($saved);
        $this->assertSame([$item], $saved[0]->items);
        $this->assertSame([], $saved[1]->items);
        $this->assertSame(2, $saved[1]->noteCount);
    }

    #[Test]
    public function execute_counts_only_returned_headers_when_the_client_returns_fewer_than_requested(): void
    {
        [$found, $missing] = self::guids(2);

        $this->client->shouldReceive('getPurchaseOrderHeadersBatch')->once()->andReturn([
            $found->value => ['header' => self::header($found), 'noteCount' => 0],
        ]);
        $this->client->shouldReceive('getPurchaseOrderItemsBatch')->once()->andReturn([]);
        $this->repository->shouldReceive('saveCoresBatch')->once()->with(Mockery::on(
            static fn(array $cores): bool => \count($cores) === 1
                && $cores[0]->header->pkPurchaseId->value === $found->value,
        ));
        $this->logger->shouldReceive('info')->once()->with('Purchase order core sync completed', [
            'total_ids' => 2,
            'fetched' => 1,
            'saved' => 1,
            'failed' => 0,
        ]);

        $result = $this->useCase->execute([$found, $missing]);

        $this->assertSame(1, $result->fetched);
        $this->assertSame(1, $result->saved);
    }

    #[Test]
    public function execute_saves_an_empty_batch_when_the_client_returns_no_headers(): void
    {
        [$id] = self::guids(1);

        $this->client->shouldReceive('getPurchaseOrderHeadersBatch')->once()->andReturn([]);
        $this->client->shouldReceive('getPurchaseOrderItemsBatch')->once()->andReturn([]);
        $this->repository->shouldReceive('saveCoresBatch')->once()->with([]);

        $result = $this->useCase->execute([$id]);

        $this->assertSame(0, $result->fetched);
        $this->assertSame(0, $result->saved);
        $this->assertSame(0, $result->failed);
    }

    #[Test]
    public function execute_does_not_save_when_the_header_fetch_fails(): void
    {
        [$id] = self::guids(1);

        $this->client->shouldReceive('getPurchaseOrderHeadersBatch')->once()
            ->andThrow(new ExternalServiceUnavailableException('linnworks'));
        $this->client->shouldNotReceive('getPurchaseOrderItemsBatch');
        $this->repository->shouldNotReceive('saveCoresBatch');

        $this->expectException(ExternalServiceUnavailableException::class);

        $this->useCase->execute([$id]);
    }

    #[Test]
    public function execute_propagates_a_failed_batch_save(): void
    {
        [$id] = self::guids(1);

        $this->client->shouldReceive('getPurchaseOrderHeadersBatch')->once()->andReturn([
            $id->value => ['header' => self::header($id), 'noteCount' => 0],
        ]);
        $this->client->shouldReceive('getPurchaseOrderItemsBatch')->once()->andReturn([]);
        $this->repository->shouldReceive('saveCoresBatch')->once()
            ->andThrow(new DatabaseOperationFailedException('saveCoresBatch', 'db down'));
        $this->logger->shouldNotReceive('info')->with('Purchase order core sync completed', Mockery::any());

        $this->expectException(DatabaseOperationFailedException::class);

        $this->useCase->execute([$id]);
    }

    /**
     * @param int<1, max> $count
     *
     * @return non-empty-list<Guid>
     */
    private static function guids(int $count): array
    {
        $ids = [];
        for ($i = 1; $i <= $count; $i++) {
            $ids[] = new Guid(\sprintf('00000000-0000-4000-8000-%012d', $i));
        }

        return $ids;
    }

    private static function item(int $n): PurchaseOrderItem
    {
        return new PurchaseOrderItem(
            pkPurchaseItemId: new Guid(\sprintf('33333333-3333-4333-8333-%012d', $n)),
            fkStockItemId: new Guid(\sprintf('44444444-4444-4444-8444-%012d', $n)),
            quantity: $n,
            delivered: 0,
            packQuantity: 1,
            packSize: 1,
            cost: 1.5,
            tax: 0.3,
            taxRate: null,
            sortOrder: $n,
        );
    }

    private static function header(Guid $id): PurchaseOrderHeader
    {
        return new PurchaseOrderHeader(
            pkPurchaseId: $id,
            fkSupplierId: new Guid('11111111-1111-4111-8111-111111111111'),
            fkLocationId: new Guid('22222222-2222-4222-8222-222222222222'),
            externalInvoiceNumber: 'PO-' . $id->value,
            status: PurchaseOrderStatus::Open,
            locked: false,
            lineCount: 0,
            deliveredLinesCount: 0,
            currency: 'GBP',
            supplierReferenceNumber: '',
            unitAmountTaxIncludedType: 0,
            postagePaid: Money::zeroRated(0.0),
            totalCost: 0.0,
            taxPaid: 0.0,
            shippingTaxRate: null,
            conversionRate: 1.0,
            convertedShippingCost: 0.0,
            convertedShippingTax: 0.0,
            convertedOtherCost: 0.0,
            convertedOtherTax: 0.0,
            convertedGrandTotal: 0.0,
        );
    }
}
