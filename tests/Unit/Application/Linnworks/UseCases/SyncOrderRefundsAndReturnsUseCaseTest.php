<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Linnworks\UseCases;

use App\Application\Contracts\Linnworks\OrderDashboardsClientInterface;
use App\Application\Contracts\Linnworks\OrderRefundHeaderRepositoryInterface;
use App\Application\Contracts\Linnworks\OrderRefundRepositoryInterface;
use App\Application\Contracts\Linnworks\OrderReturnRepositoryInterface;
use App\Application\Linnworks\DTOs\LinnworksOrderRefundDTO;
use App\Application\Linnworks\DTOs\LinnworksOrderRefundHeaderDTO;
use App\Application\Linnworks\DTOs\LinnworksOrderReturnDTO;
use App\Application\Linnworks\UseCases\SyncOrderRefundsAndReturnsUseCase;
use App\Domain\ValueObjects\DateRange;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(SyncOrderRefundsAndReturnsUseCase::class)]
final class SyncOrderRefundsAndReturnsUseCaseTest extends TestCase
{
    private const string ORDER_ID = 'aaaaaaaa-0000-4000-8000-000000000001';

    private OrderDashboardsClientInterface&MockInterface $client;

    private OrderRefundHeaderRepositoryInterface&MockInterface $headers;

    private OrderRefundRepositoryInterface&MockInterface $refunds;

    private OrderReturnRepositoryInterface&MockInterface $returns;

    private LoggerInterface&MockInterface $logger;

    private SyncOrderRefundsAndReturnsUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Mockery::mock(OrderDashboardsClientInterface::class);
        $this->headers = Mockery::mock(OrderRefundHeaderRepositoryInterface::class);
        $this->refunds = Mockery::mock(OrderRefundRepositoryInterface::class);
        $this->returns = Mockery::mock(OrderReturnRepositoryInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class);

        $this->useCase = new SyncOrderRefundsAndReturnsUseCase(
            $this->client,
            $this->headers,
            $this->refunds,
            $this->returns,
            $this->logger,
        );
    }

    #[Test]
    public function window_sync_fetches_each_dataset_for_the_window_and_upserts_without_deleting(): void
    {
        $from = new DateTimeImmutable('2026-12-01T00:00:00+00:00');
        $to = new DateTimeImmutable('2026-12-02T00:00:00+00:00');
        $headerRows = [self::header(1), self::header(2)];
        $refundRows = [self::refund('r-1')];
        $returnRows = [self::return(10), self::return(11), self::return(12)];

        $this->client->expects('getRefundHeaders')->with($from, $to)->andReturn($headerRows);
        $this->client->expects('getRefunds')->with($from, $to)->andReturn($refundRows);
        $this->client->expects('getReturns')->with($from, $to)->andReturn($returnRows);
        $this->headers->expects('upsertAll')->with($headerRows);
        $this->refunds->expects('upsertAll')->with($refundRows);
        $this->returns->expects('upsertAll')->with($returnRows);
        $this->headers->shouldNotReceive('deleteAllExcept');
        $this->refunds->shouldNotReceive('deleteAllExcept');
        $this->returns->shouldNotReceive('deleteAllExcept');

        $this->logger->expects('info')->with('Starting Linnworks refund and return window sync', [
            'from' => '2026-12-01T00:00:00+00:00',
            'to' => '2026-12-02T00:00:00+00:00',
        ]);
        $this->logger->expects('info')->with('Linnworks refund and return window sync completed', [
            'refund_headers' => 2,
            'refunds' => 1,
            'returns' => 3,
        ]);

        $this->useCase->sync(new DateRange($from, $to));
    }

    #[Test]
    public function full_sync_upserts_every_dataset_and_deletes_rows_missing_from_the_fetch(): void
    {
        $headerRows = [self::header(1), self::header(2)];
        $refundRows = [self::refund('r-1'), self::refund('r-2')];
        $returnRows = [self::return(10)];

        $this->client->expects('getRefundHeaders')->withNoArgs()->andReturn($headerRows);
        $this->client->expects('getRefunds')->withNoArgs()->andReturn($refundRows);
        $this->client->expects('getReturns')->withNoArgs()->andReturn($returnRows);
        $this->headers->expects('upsertAll')->with($headerRows);
        $this->refunds->expects('upsertAll')->with($refundRows);
        $this->returns->expects('upsertAll')->with($returnRows);
        $this->headers->expects('deleteAllExcept')->with([1, 2])->andReturn(4);
        $this->refunds->expects('deleteAllExcept')->with(['r-1', 'r-2'])->andReturn(5);
        $this->returns->expects('deleteAllExcept')->with([10])->andReturn(6);

        $this->logger->expects('info')->with('Starting Linnworks refund and return full sync');
        $this->logger->expects('info')->with('Linnworks refund and return full sync completed', [
            'refund_headers' => 2,
            'refund_headers_deleted' => 4,
            'refunds' => 2,
            'refunds_deleted' => 5,
            'returns' => 1,
            'returns_deleted' => 6,
        ]);

        $this->useCase->sync();
    }

    #[Test]
    public function full_sync_never_deletes_a_dataset_whose_fetch_came_back_empty(): void
    {
        $refundRows = [self::refund('r-1')];

        $this->client->expects('getRefundHeaders')->withNoArgs()->andReturn([]);
        $this->client->expects('getRefunds')->withNoArgs()->andReturn($refundRows);
        $this->client->expects('getReturns')->withNoArgs()->andReturn([]);
        $this->headers->shouldNotReceive('upsertAll');
        $this->headers->shouldNotReceive('deleteAllExcept');
        $this->refunds->expects('upsertAll')->with($refundRows);
        $this->refunds->expects('deleteAllExcept')->with(['r-1'])->andReturn(0);
        $this->returns->shouldNotReceive('upsertAll');
        $this->returns->shouldNotReceive('deleteAllExcept');

        $this->logger->expects('info')->with('Starting Linnworks refund and return full sync');
        $this->logger->expects('warning')->with('Linnworks full refund header sync returned no rows; nothing deleted');
        $this->logger->expects('warning')->with('Linnworks full return sync returned no rows; nothing deleted');
        $this->logger->expects('info')->with('Linnworks refund and return full sync completed', [
            'refund_headers' => 0,
            'refund_headers_deleted' => 0,
            'refunds' => 1,
            'refunds_deleted' => 0,
            'returns' => 0,
            'returns_deleted' => 0,
        ]);

        $this->useCase->sync();
    }

    #[Test]
    public function full_sync_with_no_refund_rows_keeps_the_stored_refunds(): void
    {
        $this->client->expects('getRefundHeaders')->withNoArgs()->andReturn([self::header(7)]);
        $this->client->expects('getRefunds')->withNoArgs()->andReturn([]);
        $this->client->expects('getReturns')->withNoArgs()->andReturn([self::return(8)]);
        $this->headers->expects('upsertAll');
        $this->headers->expects('deleteAllExcept')->with([7])->andReturn(1);
        $this->refunds->shouldNotReceive('upsertAll');
        $this->refunds->shouldNotReceive('deleteAllExcept');
        $this->returns->expects('upsertAll');
        $this->returns->expects('deleteAllExcept')->with([8])->andReturn(2);

        $this->logger->expects('info')->with('Starting Linnworks refund and return full sync');
        $this->logger->expects('warning')->with('Linnworks full refund sync returned no rows; nothing deleted');
        $this->logger->expects('info')->with('Linnworks refund and return full sync completed', [
            'refund_headers' => 1,
            'refund_headers_deleted' => 1,
            'refunds' => 0,
            'refunds_deleted' => 0,
            'returns' => 1,
            'returns_deleted' => 2,
        ]);

        $this->useCase->sync();
    }

    private static function header(int $id): LinnworksOrderRefundHeaderDTO
    {
        return new LinnworksOrderRefundHeaderDTO(
            pkRefundHeaderId: $id,
            fkOrderId: self::ORDER_ID,
            createdDate: new DateTimeImmutable('2026-12-01T09:00:00+00:00'),
            lastActionedDate: null,
            numOrderId: 1000 + $id,
            orderSource: 'SHOPWIRED',
            orderSubSource: 'web',
            status: 1,
            subStatus: null,
            externalReference: null,
            actioned: false,
            amount: '10.00',
            currency: 'GBP',
            channelInitiated: false,
        );
    }

    private static function refund(string $rowId): LinnworksOrderRefundDTO
    {
        return new LinnworksOrderRefundDTO(
            pkRefundRowId: $rowId,
            fkOrderId: self::ORDER_ID,
            reason: 'Damaged',
            amount: '5.00',
            fkBankId: 'bank-1',
            fkOrderItemId: null,
            actioned: true,
            accountingExported: false,
            createDate: new DateTimeImmutable('2026-12-01T09:00:00+00:00'),
            refundReference: null,
            cancellationQuantity: null,
            fkOrderItemReturnId: null,
            actionDate: null,
            refundStatus: null,
            channelReason: null,
            channelReasonSec: null,
            retryCount: 0,
            isShippingRefund: null,
            isAdditionalRefund: null,
            isChannelInitiated: false,
            subStatusTag: null,
            fkRefundHeaderId: null,
            refundedUnit: 1,
            internal: null,
            ignoredValidation: null,
            reasonCategory: null,
            insufficientRefundTag: null,
            insufficientRefundNote: null,
            headerActioned: null,
        );
    }

    private static function return(int $id): LinnworksOrderReturnDTO
    {
        $date = new DateTimeImmutable('2026-12-01T09:00:00+00:00');

        return new LinnworksOrderReturnDTO(
            pkReturnId: $id,
            rowType: 'RETURN',
            returnReference: "RMA-{$id}",
            fkOrderId: self::ORDER_ID,
            fkOrderItemRowId: null,
            channelReason: null,
            channelReasonSec: null,
            reason: 'Faulty',
            category: 'Return',
            returnQty: 1,
            fkReturnLocationId: null,
            scrapped: false,
            scrapQty: null,
            lastDate: $date,
            fkNewOrderId: null,
            fkNewOrderItemRowId: null,
            fkNewStockItemId: null,
            newQty: null,
            pendingRefundAmount: null,
            additionalCost: null,
            fkRefundRowId: null,
            returnDate: $date,
            bLogicalDelete: false,
            fkOrderItemBatchId: null,
            rmaHeaderId: 1,
            statusHeader: 0,
            statusTag: null,
            actioned: false,
            actionedDate: null,
            despatchLocationId: null,
            batchInventoryId: null,
            lastState: null,
            binrackOverride: null,
        );
    }
}
