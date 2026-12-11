<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Linnworks\UseCases;

use App\Application\Contracts\Linnworks\LinnworksOrderRepositoryInterface;
use App\Application\Contracts\Linnworks\OrderClientInterface;
use App\Application\Linnworks\UseCases\BackfillLinnworksOrdersUseCase;
use App\Application\Results\SaveManyResult;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Linnworks\ValueObjects\LinnworksOrder;
use App\Domain\ValueObjects\Guid;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Generator;
use Mockery;
use Mockery\Matcher\Closure;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(BackfillLinnworksOrdersUseCase::class)]
final class BackfillLinnworksOrdersUseCaseTest extends TestCase
{
    private OrderClientInterface&MockInterface $orderClient;

    private LinnworksOrderRepositoryInterface&MockInterface $orderRepository;

    private LoggerInterface&MockInterface $logger;

    private BackfillLinnworksOrdersUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->orderClient = Mockery::mock(OrderClientInterface::class);
        $this->orderRepository = Mockery::mock(LinnworksOrderRepositoryInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class);

        $this->useCase = new BackfillLinnworksOrdersUseCase(
            $this->orderClient,
            $this->orderRepository,
            $this->logger,
        );
    }

    #[Test]
    public function execute_returns_empty_result_without_calling_client_when_no_ids_given(): void
    {
        $this->orderClient->shouldNotReceive('iterateOrdersByIds');
        $this->orderRepository->shouldNotReceive('saveMany');

        $this->logger
            ->shouldReceive('info')
            ->once()
            ->with('Linnworks order backfill starting', ['total_ids' => 0]);
        $this->logger
            ->shouldReceive('info')
            ->once()
            ->with('Linnworks order backfill skipped: no order IDs provided');

        $result = $this->useCase->execute([]);

        $this->assertTrue($result->isEmpty());
        $this->assertSame(0, $result->fetched);
        $this->assertSame(0, $result->saved);
        $this->assertSame(0, $result->failed);
        $this->assertSame([], $result->failedReferences);
        $this->assertNull($result->latestLastUpdated);
    }

    #[Test]
    public function execute_returns_zero_totals_without_saving_when_client_yields_no_chunks(): void
    {
        $ids = [new Guid('00000000-0000-0000-0000-000000000001')];

        $this->orderClient
            ->shouldReceive('iterateOrdersByIds')
            ->once()
            ->with($ids)
            ->andReturn($this->chunks([]));
        $this->orderRepository->shouldNotReceive('saveMany');

        $this->logger->shouldReceive('info')->once()->with('Linnworks order backfill starting', ['total_ids' => 1]);
        $this->logger
            ->shouldReceive('info')
            ->once()
            ->with('Linnworks order backfill completed', $this->completedContext(1, 0, 0, 0));

        $result = $this->useCase->execute($ids);

        $this->assertSame(0, $result->fetched);
        $this->assertSame(0, $result->saved);
        $this->assertSame(0, $result->failed);
        $this->assertSame([], $result->failedReferences);
    }

    #[Test]
    public function execute_flushes_remaining_buffer_as_final_batch_when_fewer_than_five_chunks(): void
    {
        $ids = $this->guids(3);
        $chunk1 = [$this->createOrder(1), $this->createOrder(2)];
        $chunk2 = [$this->createOrder(3)];

        $this->orderClient
            ->shouldReceive('iterateOrdersByIds')
            ->once()
            ->with($ids)
            ->andReturn($this->chunks([$chunk1, $chunk2]));

        $this->orderRepository
            ->shouldReceive('saveMany')
            ->once()
            ->with([...$chunk1, ...$chunk2])
            ->andReturn(SaveManyResult::success(3));

        $this->logger->shouldReceive('info')->once()->with('Linnworks order backfill starting', ['total_ids' => 3]);
        $this->logger
            ->shouldReceive('debug')
            ->once()
            ->with('Fetched order chunk by IDs', ['chunk' => 1, 'count' => 2, 'buffer_size' => 2]);
        $this->logger
            ->shouldReceive('debug')
            ->once()
            ->with('Fetched order chunk by IDs', ['chunk' => 2, 'count' => 1, 'buffer_size' => 3]);
        $this->logger
            ->shouldReceive('debug')
            ->once()
            ->with('Flushing backfill batch to database', ['batch' => 'final', 'count' => 3]);
        $this->logger
            ->shouldReceive('info')
            ->once()
            ->with('Linnworks order backfill completed', $this->completedContext(3, 3, 3, 0));

        $result = $this->useCase->execute($ids);

        $this->assertSame(3, $result->fetched);
        $this->assertSame(3, $result->saved);
        $this->assertSame(0, $result->failed);
        $this->assertTrue($result->allSaved());
    }

    #[Test]
    public function execute_flushes_after_five_chunks_and_skips_final_flush_when_buffer_is_empty(): void
    {
        $ids = $this->guids(10);
        $chunks = $this->orderChunks(5, 2);

        $this->orderClient
            ->shouldReceive('iterateOrdersByIds')
            ->once()
            ->with($ids)
            ->andReturn($this->chunks($chunks));

        $this->orderRepository
            ->shouldReceive('saveMany')
            ->once()
            ->with(\array_merge(...$chunks))
            ->andReturn(SaveManyResult::success(10));

        $this->logger->shouldReceive('info')->once()->with('Linnworks order backfill starting', ['total_ids' => 10]);
        $this->logger->shouldReceive('debug')->times(5)->with('Fetched order chunk by IDs', Mockery::type('array'));
        $this->logger
            ->shouldReceive('debug')
            ->once()
            ->with('Flushing backfill batch to database', ['batch' => 0, 'count' => 10]);
        $this->logger
            ->shouldReceive('info')
            ->once()
            ->with('Linnworks order backfill completed', $this->completedContext(10, 10, 10, 0));

        $result = $this->useCase->execute($ids);

        $this->assertSame(10, $result->fetched);
        $this->assertSame(10, $result->saved);
        $this->assertSame(0, $result->failed);
    }

    #[Test]
    public function execute_saves_full_batch_then_final_remainder_and_sums_totals(): void
    {
        $ids = $this->guids(7);
        $chunks = $this->orderChunks(7, 1);

        $this->orderClient
            ->shouldReceive('iterateOrdersByIds')
            ->once()
            ->with($ids)
            ->andReturn($this->chunks($chunks));

        $this->orderRepository
            ->shouldReceive('saveMany')
            ->once()
            ->ordered()
            ->with(\array_merge(...\array_slice($chunks, 0, 5)))
            ->andReturn(SaveManyResult::success(5));
        $this->orderRepository
            ->shouldReceive('saveMany')
            ->once()
            ->ordered()
            ->with(\array_merge(...\array_slice($chunks, 5, 2)))
            ->andReturn(SaveManyResult::success(2));

        $this->logger->shouldReceive('info')->once()->with('Linnworks order backfill starting', ['total_ids' => 7]);
        $this->logger->shouldReceive('debug')->times(7)->with('Fetched order chunk by IDs', Mockery::type('array'));
        $this->logger
            ->shouldReceive('debug')
            ->once()
            ->with('Flushing backfill batch to database', ['batch' => 0, 'count' => 5]);
        $this->logger
            ->shouldReceive('debug')
            ->once()
            ->with('Flushing backfill batch to database', ['batch' => 'final', 'count' => 2]);
        $this->logger
            ->shouldReceive('info')
            ->once()
            ->with('Linnworks order backfill completed', $this->completedContext(7, 7, 7, 0));

        $result = $this->useCase->execute($ids);

        $this->assertSame(7, $result->fetched);
        $this->assertSame(7, $result->saved);
        $this->assertSame(0, $result->failed);
        $this->assertTrue($result->allSaved());
    }

    #[Test]
    public function execute_logs_error_and_collects_failed_references_across_batches(): void
    {
        $ids = $this->guids(6);
        $chunks = $this->orderChunks(6, 1);
        $firstFailed = ['00000000-0000-0000-0000-000000000002'];
        $finalFailed = ['00000000-0000-0000-0000-000000000006'];

        $this->orderClient
            ->shouldReceive('iterateOrdersByIds')
            ->once()
            ->with($ids)
            ->andReturn($this->chunks($chunks));

        $this->orderRepository
            ->shouldReceive('saveMany')
            ->once()
            ->ordered()
            ->andReturn(new SaveManyResult(succeeded: 4, failed: 1, failedReferences: $firstFailed));
        $this->orderRepository
            ->shouldReceive('saveMany')
            ->once()
            ->ordered()
            ->andReturn(SaveManyResult::failure($finalFailed));

        $this->logger->shouldReceive('info')->once()->with('Linnworks order backfill starting', ['total_ids' => 6]);
        $this->logger->shouldReceive('debug')->times(6)->with('Fetched order chunk by IDs', Mockery::type('array'));
        $this->logger->shouldReceive('debug')->twice()->with('Flushing backfill batch to database', Mockery::type('array'));
        $this->logger
            ->shouldReceive('error')
            ->once()
            ->with('Failed to save some backfill orders to database', [
                'batch' => 0,
                'failed_count' => 1,
                'failed_ids' => $firstFailed,
            ]);
        $this->logger
            ->shouldReceive('error')
            ->once()
            ->with('Failed to save some backfill orders to database', [
                'batch' => 'final',
                'failed_count' => 1,
                'failed_ids' => $finalFailed,
            ]);
        $this->logger
            ->shouldReceive('info')
            ->once()
            ->with('Linnworks order backfill completed', $this->completedContext(6, 6, 4, 2));

        $result = $this->useCase->execute($ids);

        $this->assertSame(6, $result->fetched);
        $this->assertSame(4, $result->saved);
        $this->assertSame(2, $result->failed);
        $this->assertSame([...$firstFailed, ...$finalFailed], $result->failedReferences);
        $this->assertTrue($result->hasFailures());
        $this->assertFalse($result->allSaved());
    }

    #[Test]
    public function execute_logs_progress_every_fifth_flushed_batch(): void
    {
        $ids = $this->guids(25);
        $chunks = $this->orderChunks(25, 1);

        $this->orderClient
            ->shouldReceive('iterateOrdersByIds')
            ->once()
            ->with($ids)
            ->andReturn($this->chunks($chunks));

        $this->orderRepository
            ->shouldReceive('saveMany')
            ->times(5)
            ->with(Mockery::on(static fn(array $orders): bool => \count($orders) === 5))
            ->andReturn(SaveManyResult::success(5));

        $this->logger->shouldReceive('info')->once()->with('Linnworks order backfill starting', ['total_ids' => 25]);
        $this->logger->shouldReceive('debug')->times(25)->with('Fetched order chunk by IDs', Mockery::type('array'));
        $this->logger->shouldReceive('debug')->times(5)->with('Flushing backfill batch to database', Mockery::type('array'));
        $this->logger
            ->shouldReceive('info')
            ->once()
            ->with('Linnworks order backfill progress', $this->completedContext(null, 25, 25, 0));
        $this->logger
            ->shouldReceive('info')
            ->once()
            ->with('Linnworks order backfill completed', $this->completedContext(25, 25, 25, 0));

        $result = $this->useCase->execute($ids);

        $this->assertSame(25, $result->fetched);
        $this->assertSame(25, $result->saved);
    }

    #[Test]
    public function execute_does_not_log_progress_before_fifth_flushed_batch(): void
    {
        $ids = $this->guids(20);
        $chunks = $this->orderChunks(20, 1);

        $this->orderClient
            ->shouldReceive('iterateOrdersByIds')
            ->once()
            ->andReturn($this->chunks($chunks));

        $this->orderRepository
            ->shouldReceive('saveMany')
            ->times(4)
            ->andReturn(SaveManyResult::success(5));

        $this->logger->shouldReceive('info')->once()->with('Linnworks order backfill starting', ['total_ids' => 20]);
        $this->logger->shouldReceive('debug')->times(20)->with('Fetched order chunk by IDs', Mockery::type('array'));
        $this->logger->shouldReceive('debug')->times(4)->with('Flushing backfill batch to database', Mockery::type('array'));
        $this->logger->shouldNotReceive('info')->with('Linnworks order backfill progress', Mockery::type('array'));
        $this->logger
            ->shouldReceive('info')
            ->once()
            ->with('Linnworks order backfill completed', $this->completedContext(20, 20, 20, 0));

        $result = $this->useCase->execute($ids);

        $this->assertSame(20, $result->fetched);
        $this->assertSame(20, $result->saved);
    }

    #[Test]
    public function execute_propagates_client_exception_without_saving_or_completing(): void
    {
        $ids = $this->guids(2);

        $this->orderClient
            ->shouldReceive('iterateOrdersByIds')
            ->once()
            ->with($ids)
            ->andReturn($this->failingChunks());
        $this->orderRepository->shouldNotReceive('saveMany');

        $this->logger->shouldReceive('info')->once()->with('Linnworks order backfill starting', ['total_ids' => 2]);
        $this->logger
            ->shouldReceive('debug')
            ->once()
            ->with('Fetched order chunk by IDs', ['chunk' => 1, 'count' => 1, 'buffer_size' => 1]);
        $this->logger->shouldNotReceive('info')->with('Linnworks order backfill completed', Mockery::type('array'));

        $this->expectException(AuthenticationExpiredException::class);

        $this->useCase->execute($ids);
    }

    /**
     * Context shape logged by the use case; memory figures are matched by type as they vary per run.
     */
    private function completedContext(?int $totalIds, int $fetched, int $saved, int $failed): Closure
    {
        return Mockery::on(static function (mixed $context) use ($totalIds, $fetched, $saved, $failed): bool {
            if (!\is_array($context)) {
                return false;
            }

            $expectedKeys = $totalIds === null
                ? ['fetched', 'saved', 'failed', 'memory_current_mb', 'memory_peak_mb']
                : ['total_ids', 'fetched', 'saved', 'failed', 'memory_current_mb', 'memory_peak_mb'];

            return \array_keys($context) === $expectedKeys
                && ($totalIds === null || $context['total_ids'] === $totalIds)
                && $context['fetched'] === $fetched
                && $context['saved'] === $saved
                && $context['failed'] === $failed
                && \is_float($context['memory_current_mb'])
                && \is_float($context['memory_peak_mb']);
        });
    }

    /**
     * @return list<Guid>
     */
    private function guids(int $count): array
    {
        $ids = [];
        for ($i = 1; $i <= $count; $i++) {
            $ids[] = new Guid(\sprintf('00000000-0000-0000-0000-%012d', $i));
        }

        return $ids;
    }

    /**
     * @return list<list<LinnworksOrder>>
     */
    private function orderChunks(int $chunkCount, int $ordersPerChunk): array
    {
        $chunks = [];
        $sequence = 1;
        for ($c = 0; $c < $chunkCount; $c++) {
            $chunk = [];
            for ($o = 0; $o < $ordersPerChunk; $o++) {
                $chunk[] = $this->createOrder($sequence++);
            }
            $chunks[] = $chunk;
        }

        return $chunks;
    }

    /**
     * @param list<list<LinnworksOrder>> $chunks
     *
     * @return Generator<int, list<LinnworksOrder>, mixed, void>
     */
    private function chunks(array $chunks): Generator
    {
        foreach ($chunks as $index => $orders) {
            yield $index + 1 => $orders;
        }
    }

    /**
     * @return Generator<int, list<LinnworksOrder>, mixed, void>
     */
    private function failingChunks(): Generator
    {
        yield 1 => [$this->createOrder(1)];

        throw new AuthenticationExpiredException('Linnworks', 'Linnworks token expired');
    }

    private function createOrder(int $sequence): LinnworksOrder
    {
        return new LinnworksOrder(
            orderId: new Guid(\sprintf('00000000-0000-0000-0000-%012d', $sequence)),
            numOrderId: IntId::from(1000 + $sequence),
            processed: true,
            lastUpdated: new DateTimeImmutable('2026-03-19 11:00:00'),
            referenceNum: "REF-{$sequence}",
            externalReferenceNum: '',
            status: 1,
            isCancelled: false,
            fulfilmentLocationId: '00000000-0000-0000-0000-000000000000',
            source: 'SHOPWIRED',
            subSource: 'web',
            totalCharge: 29.99,
            subtotal: 24.99,
            tax: 5.00,
            paymentMethod: 'PayPal',
            paymentMethodId: new Guid('00000000-0000-0000-0000-000000000099'),
            currency: 'GBP',
            postalServiceName: 'Royal Mail',
            vendor: 'Royal Mail',
            trackingNumber: '',
            postageCost: 3.99,
            postageCostExTax: 3.33,
            channelBuyerName: 'Test Buyer',
            shipEmail: 'test@example.com',
            shipFullName: 'Test Buyer',
            shipCompany: '',
            shipAddress1: '123 Test St',
            shipAddress2: '',
            shipAddress3: '',
            shipTown: 'London',
            shipPostcode: 'SW1A 1AA',
            shipCountry: 'United Kingdom',
            billFullName: 'Test Buyer',
            billCompany: '',
            billAddress1: '123 Test St',
            billAddress2: '',
            billAddress3: '',
            billTown: 'London',
            billPostcode: 'SW1A 1AA',
            billCountry: 'United Kingdom',
        );
    }
}
