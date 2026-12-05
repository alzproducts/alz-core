<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\QuickBooks;

use App\Application\Contracts\QuickBooks\OrderSyncRunRepositoryInterface;
use App\Application\QuickBooks\OrderSync\DTOs\OrderChunkRunDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderRangeRunDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncChunkDTO;
use App\Application\QuickBooks\OrderSync\Enums\OrderSyncTrigger;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\Jobs\QuickBooks\SyncQuickBooksOrderChunkJob;
use App\Infrastructure\Jobs\QuickBooks\SyncQuickBooksOrderRangeJob;
use App\Infrastructure\QuickBooks\Dispatchers\QueuedOrderSyncDispatcher;
use Closure;
use DateTimeImmutable;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use Illuminate\Contracts\Queue\Queue as QueueConnection;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Testing\Fakes\QueueFake;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Fixtures\QuickBooks\SpyOrderSyncRunRepository;
use Tests\TestCase;

#[CoversClass(QueuedOrderSyncDispatcher::class)]
final class QueuedOrderSyncDispatcherTest extends TestCase
{
    private const string RUN_ID = '5d0c6a1e-8f2b-4c3d-9e7a-1b2c3d4e5f60';

    /**
     * @return iterable<string, array{Closure(QueuedOrderSyncDispatcher): void, class-string}>
     */
    public static function countedDispatches(): iterable
    {
        yield 'range' => [static fn(QueuedOrderSyncDispatcher $dispatcher) => $dispatcher->dispatchRange(self::rangeRun()), SyncQuickBooksOrderRangeJob::class];
        yield 'chunk' => [static fn(QueuedOrderSyncDispatcher $dispatcher) => $dispatcher->dispatchChunk(self::chunkRun()), SyncQuickBooksOrderChunkJob::class];
    }

    /**
     * @param Closure(QueuedOrderSyncDispatcher): void $dispatch
     * @param class-string $job
     */
    #[Test]
    #[DataProvider('countedDispatches')]
    public function the_open_job_is_counted_before_the_job_is_pushed(Closure $dispatch, string $job): void
    {
        $queue = Queue::fake();
        $pushedWhenCounted = null;
        $runs = $this->createMock(OrderSyncRunRepositoryInterface::class);
        $runs->expects(self::once())->method('addOpenJob')->with(self::RUN_ID)
            ->willReturnCallback(static function () use ($queue, &$pushedWhenCounted): void {
                $pushedWhenCounted = self::pushedCount($queue);
            });
        $runs->expects(self::never())->method('removeOpenJob');

        $dispatch(new QueuedOrderSyncDispatcher($this->app->make(QueueFactory::class), $runs, 1));

        self::assertSame(0, $pushedWhenCounted);
        Queue::assertPushed($job, 1);
    }

    /**
     * @param Closure(QueuedOrderSyncDispatcher): void $dispatch
     * @param class-string $job
     */
    #[Test]
    #[DataProvider('countedDispatches')]
    public function a_failed_push_takes_the_open_job_back_and_rethrows(Closure $dispatch, string $job): void
    {
        $failure = new RuntimeException('queue unreachable');
        $attempted = null;
        $refuse = static function (object $pushed) use ($failure, &$attempted): never {
            $attempted = $pushed::class;

            throw $failure;
        };
        $connection = $this->createStub(QueueConnection::class);
        $connection->method('push')->willReturnCallback($refuse);
        $queue = $this->createStub(QueueFactory::class);
        $queue->method('connection')->willReturn($connection);
        $this->app->instance(QueueFactory::class, $queue);
        $runs = new SpyOrderSyncRunRepository();

        try {
            $dispatch(new QueuedOrderSyncDispatcher($queue, $runs, 1));
            self::fail('The push failure was swallowed');
        } catch (RuntimeException $thrown) {
            self::assertSame($failure, $thrown);
        }

        self::assertSame($job, $attempted);
        self::assertSame([['addOpenJob', self::RUN_ID], ['removeOpenJob', self::RUN_ID]], $runs->calls);
    }

    private static function pushedCount(QueueFake $queue): int
    {
        return \count($queue->pushedJobs());
    }

    private static function rangeRun(): OrderRangeRunDTO
    {
        return new OrderRangeRunDTO('9130000000000001', new DateRange(new DateTimeImmutable('2031-07-15'), new DateTimeImmutable('2031-07-15')), true, self::RUN_ID);
    }

    private static function chunkRun(): OrderChunkRunDTO
    {
        return new OrderChunkRunDTO(new OrderSyncChunkDTO('9130000000000001', [1, 2], false, OrderSyncTrigger::Range, self::RUN_ID));
    }
}
