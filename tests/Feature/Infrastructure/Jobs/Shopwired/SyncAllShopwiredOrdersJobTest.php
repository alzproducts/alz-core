<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Jobs\Shopwired;

use App\Application\Contracts\Shopwired\OrderClientInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Shopwired\SyncAllShopwiredOrdersJob;
use App\Infrastructure\Jobs\Shopwired\SyncShopwiredOrdersRangeJob;
use App\Infrastructure\Shopwired\Clients\OrderClient;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use Carbon\CarbonImmutable;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Unit\Infrastructure\Shopwired\Fixtures\ShopwiredOrderPayload;

#[CoversClass(SyncAllShopwiredOrdersJob::class)]
final class SyncAllShopwiredOrdersJobTest extends TestCase
{
    use DatabaseTransactions;

    private const int NOVEMBER_ORDER = 2_147_297_101;

    private const int DECEMBER_ORDER = 2_147_297_102;

    private const int JANUARY_ORDER = 2_147_297_103;

    private const string NOW = '2026-01-04T01:00:00+00:00';

    /** @var array<int, string> */
    private const array CREATED_AT = [
        self::NOVEMBER_ORDER => '2025-11-20T10:00:00+00:00',
        self::DECEMBER_ORDER => '2025-12-31T23:59:59+00:00',
        self::JANUARY_ORDER => '2026-01-02T10:00:00+00:00',
    ];

    /** @var list<array{string, string}> */
    private array $requestedRanges = [];

    private ?string $failingMonth = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(self::NOW);
        Queue::fake();
        $transport = Mockery::mock(ShopwiredTransportInterface::class);
        $transport->allows('get')->andReturnUsing($this->shopwiredOrders(...));
        $this->app->instance(OrderClientInterface::class, new OrderClient($transport));
    }

    #[Test]
    public function the_full_order_sync_queues_one_job_for_every_month(): void
    {
        $this->runMonthJobs();

        self::assertSame([
            ['2026-01-01T00:00:00+00:00', self::NOW],
            ['2025-12-01T00:00:00+00:00', '2026-01-01T00:00:00+00:00'],
            ['2025-11-01T00:00:00+00:00', '2025-12-01T00:00:00+00:00'],
        ], $this->requestedRanges);
    }

    #[Test]
    public function a_failed_month_does_not_stop_the_other_months(): void
    {
        $this->failingMonth = '2025-12-01T00:00:00+00:00';

        $failures = $this->runMonthJobs();

        self::assertSame(1, $failures);
        self::assertEqualsCanonicalizing(
            [self::NOVEMBER_ORDER, self::JANUARY_ORDER],
            DB::table('shopwired.orders')->whereIn('external_id', \array_keys(self::CREATED_AT))->pluck('external_id')->all(),
        );
    }

    #[Test]
    public function the_full_order_sync_leaves_the_low_queue_free(): void
    {
        $this->app->call([new SyncAllShopwiredOrdersJob(), 'handle']);

        Queue::assertPushedTimes(SyncShopwiredOrdersRangeJob::class, 3);
        Queue::assertNotPushed(
            SyncShopwiredOrdersRangeJob::class,
            static fn(SyncShopwiredOrdersRangeJob $job): bool => $job->queue !== QueueName::Background->value,
        );

        Queue::fake();
        $this->artisan('shopwired:backfill-orders', ['--months' => 2])->assertSuccessful();

        Queue::assertPushedTimes(SyncShopwiredOrdersRangeJob::class, 2);
        Queue::assertNotPushed(
            SyncShopwiredOrdersRangeJob::class,
            static fn(SyncShopwiredOrdersRangeJob $job): bool => $job->queue !== QueueName::Low->value,
        );
    }

    /**
     * @return int how many month jobs failed
     */
    private function runMonthJobs(): int
    {
        $this->app->call([new SyncAllShopwiredOrdersJob(), 'handle']);
        $failures = 0;

        foreach (Queue::pushed(SyncShopwiredOrdersRangeJob::class) as $job) {
            try {
                $this->app->call([$job, 'handle']);
            } catch (ExternalServiceUnavailableException) {
                $failures++;
            }
        }

        return $failures;
    }

    /**
     * @param array<string, int|string> $query
     */
    private function shopwiredOrders(string $endpoint, array $query): Response
    {
        if (isset($query['from'], $query['to'])) {
            return $this->ordersInRange((int) $query['from'], (int) $query['to']);
        }

        self::assertSame(['date', 1], [$query['sort'], $query['count']]);

        return self::response([self::NOVEMBER_ORDER]);
    }

    private function ordersInRange(int $from, int $to): Response
    {
        $fromDate = CarbonImmutable::createFromTimestamp($from)->toIso8601String();
        $this->requestedRanges[] = [$fromDate, CarbonImmutable::createFromTimestamp($to)->toIso8601String()];

        if ($fromDate === $this->failingMonth) {
            throw new ExternalServiceUnavailableException('ShopWired');
        }

        return self::response(\array_keys(\array_filter(
            self::CREATED_AT,
            static fn(string $created): bool => CarbonImmutable::parse($created)->betweenIncluded(
                CarbonImmutable::createFromTimestamp($from),
                CarbonImmutable::createFromTimestamp($to),
            ),
        )));
    }

    /**
     * @param list<int> $orderIds
     */
    private static function response(array $orderIds): Response
    {
        $orders = \array_map(
            static fn(int $id): array => ShopwiredOrderPayload::order($id, 'PayPal', self::CREATED_AT[$id]),
            $orderIds,
        );

        return new Response(new PsrResponse(200, [], \json_encode($orders, JSON_THROW_ON_ERROR)));
    }
}
