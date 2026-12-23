<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Linnworks\UseCases;

use App\Application\Contracts\Linnworks\PurchaseOrderClientInterface;
use App\Application\Contracts\Linnworks\PurchaseOrderSyncRepositoryInterface;
use App\Application\Linnworks\Enums\PurchaseOrderDepth;
use App\Application\Linnworks\Results\PurchaseOrderSyncTotalsResult;
use App\Application\Linnworks\UseCases\SyncPurchaseOrderFullUseCase;
use App\Domain\Exceptions\Api\DatabaseUnavailableException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Linnworks\Enums\PurchaseOrderStatus;
use App\Domain\Linnworks\ValueObjects\PurchaseOrderCore;
use App\Domain\Linnworks\ValueObjects\PurchaseOrderFull;
use App\Domain\Linnworks\ValueObjects\PurchaseOrderHeader;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\Guid;
use Closure;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(SyncPurchaseOrderFullUseCase::class)]
#[CoversClass(PurchaseOrderSyncTotalsResult::class)]
final class SyncPurchaseOrderFullUseCaseTest extends TestCase
{
    private PurchaseOrderClientInterface&MockInterface $client;

    private PurchaseOrderSyncRepositoryInterface&MockInterface $repository;

    private LoggerInterface&MockInterface $logger;

    private SyncPurchaseOrderFullUseCase $useCase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Mockery::mock(PurchaseOrderClientInterface::class);
        $this->repository = Mockery::mock(PurchaseOrderSyncRepositoryInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class);
        $this->logger->shouldReceive('debug')->byDefault();
        $this->logger->shouldReceive('info')->byDefault();

        $this->useCase = new SyncPurchaseOrderFullUseCase($this->client, $this->repository, $this->logger);
    }

    #[Test]
    public function execute_returns_empty_result_without_fetching_when_no_ids(): void
    {
        $this->client->shouldNotReceive('getPurchaseOrder');
        $this->repository->shouldNotReceive('save');
        $this->logger->shouldReceive('info')->once()->with('Purchase order full sync skipped: no IDs provided');

        $result = $this->useCase->execute([]);

        $this->assertTrue($result->isEmpty());
        $this->assertSame(0, $result->fetched);
    }

    #[Test]
    public function execute_fetches_at_full_depth_and_saves_each_purchase_order(): void
    {
        $ids = self::guids(3);
        $fulls = [];
        foreach ($ids as $id) {
            $full = self::full($id);
            $fulls[] = $full;
            $this->client->shouldReceive('getPurchaseOrder')
                ->once()
                ->with($id, PurchaseOrderDepth::Full)
                ->andReturn($full);
        }
        foreach ($fulls as $full) {
            $this->repository->shouldReceive('save')->once()->with($full);
        }
        $this->logger->shouldReceive('info')->once()->with('Purchase order full sync completed', [
            'total_ids' => 3,
            'fetched' => 3,
            'saved' => 3,
            'failed' => 0,
        ]);

        $result = $this->useCase->execute($ids);

        $this->assertSame(3, $result->fetched);
        $this->assertSame(3, $result->saved);
        $this->assertSame(0, $result->failed);
        $this->assertSame([], $result->failedReferences);
    }

    #[Test]
    public function execute_records_failed_saves_and_continues_with_the_rest(): void
    {
        [$ok, $failsDb, $failsDuplicate] = self::guids(3);
        $this->stubFetch($ok, $failsDb, $failsDuplicate);

        $this->repository->shouldReceive('save')->once()->with(Mockery::on(self::forId($ok)));
        $this->repository->shouldReceive('save')->once()->with(Mockery::on(self::forId($failsDb)))
            ->andThrow(new DatabaseOperationFailedException('save', 'db down'));
        $this->repository->shouldReceive('save')->once()->with(Mockery::on(self::forId($failsDuplicate)))
            ->andThrow(new DuplicateRecordException('purchase_orders', 'duplicate'));

        $this->logger->shouldReceive('error')->once()->with('Failed to save purchase order full', Mockery::on(
            static fn(array $context): bool => $context['purchase_id'] === $failsDb->value && $context['batch'] === 'final',
        ));
        $this->logger->shouldReceive('error')->once()->with('Failed to save purchase order full', Mockery::on(
            static fn(array $context): bool => $context['purchase_id'] === $failsDuplicate->value,
        ));

        $result = $this->useCase->execute([$ok, $failsDb, $failsDuplicate]);

        $this->assertSame(3, $result->fetched);
        $this->assertSame(1, $result->saved);
        $this->assertSame(2, $result->failed);
        $this->assertSame([$failsDb->value, $failsDuplicate->value], $result->failedReferences);
    }

    #[Test]
    public function execute_rethrows_when_the_store_is_unavailable(): void
    {
        [$id] = self::guids(1);
        $this->stubFetch($id);
        $this->repository->shouldReceive('save')->once()
            ->andThrow(new DatabaseUnavailableException());
        $this->logger->shouldNotReceive('error');

        $this->expectException(ExternalServiceUnavailableException::class);

        $this->useCase->execute([$id]);
    }

    #[Test]
    public function execute_flushes_full_buffers_of_twenty_before_the_final_remainder(): void
    {
        $ids = self::guids(21);
        $this->stubFetch(...$ids);

        $batches = [];
        $this->logger->shouldReceive('debug')->with('Flushing purchase order full batch', Mockery::on(
            static function (array $context) use (&$batches): bool {
                $batches[] = [$context['batch'], $context['count']];

                return true;
            },
        ));
        $this->repository->shouldReceive('save')->times(21);

        $result = $this->useCase->execute($ids);

        $this->assertSame([[0, 20], ['final', 1]], $batches);
        $this->assertSame(21, $result->saved);
    }

    #[Test]
    public function execute_logs_progress_every_fifth_flushed_batch(): void
    {
        $ids = self::guids(100);
        $this->stubFetch(...$ids);
        $this->repository->shouldReceive('save')->times(100);

        $this->logger->shouldReceive('info')->once()->with('Purchase order full sync progress', [
            'batches_flushed' => 5,
            'fetched' => 100,
            'saved' => 100,
            'failed' => 0,
        ]);

        $result = $this->useCase->execute($ids);

        $this->assertSame(100, $result->saved);
    }

    #[Test]
    public function execute_does_not_log_progress_before_the_fifth_batch(): void
    {
        $ids = self::guids(80);
        $this->stubFetch(...$ids);
        $this->repository->shouldReceive('save')->times(80);

        $this->logger->shouldNotReceive('info')->with('Purchase order full sync progress', Mockery::any());

        $result = $this->useCase->execute($ids);

        $this->assertSame(80, $result->fetched);
    }

    private function stubFetch(Guid ...$ids): void
    {
        foreach ($ids as $id) {
            $this->client->shouldReceive('getPurchaseOrder')
                ->once()
                ->with($id, PurchaseOrderDepth::Full)
                ->andReturn(self::full($id));
        }
    }

    /**
     * @return Closure(PurchaseOrderFull): bool
     */
    private static function forId(Guid $id): Closure
    {
        return static fn(PurchaseOrderFull $full): bool => $full->core->header->pkPurchaseId->value === $id->value;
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

    private static function full(Guid $id): PurchaseOrderFull
    {
        $supplier = new Guid('11111111-1111-4111-8111-111111111111');
        $location = new Guid('22222222-2222-4222-8222-222222222222');
        $header = new PurchaseOrderHeader(
            pkPurchaseId: $id,
            fkSupplierId: $supplier,
            fkLocationId: $location,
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

        return new PurchaseOrderFull(
            core: new PurchaseOrderCore($header, noteCount: 0, items: []),
            additionalCosts: [],
            deliveredRecords: [],
            notes: [],
            extendedProperties: [],
        );
    }
}
