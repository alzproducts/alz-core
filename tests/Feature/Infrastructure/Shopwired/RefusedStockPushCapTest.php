<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Application\Contracts\Inventory\ProductStockRepositoryInterface;
use App\Application\Inventory\UseCases\SyncDeltaStockToShopwiredUseCase;
use App\Application\Inventory\UseCases\SyncFullStockToShopwiredUseCase;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Infrastructure\Shopwired\Clients\StockClient;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use App\Infrastructure\Shopwired\PoolPostResult;
use App\Infrastructure\Shopwired\Repositories\EloquentProductStockRepository;
use DateTimeImmutable;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Log\LoggerInterface;
use Tests\Advanced\Stock\FreeLock;
use Tests\Advanced\Stock\InMemoryLinnworks;
use Tests\Advanced\Stock\InMemorySyncCursor;
use Tests\Feature\Concerns\SeedsShopwiredProductSkus;
use Tests\TestCase;

#[CoversClass(SyncDeltaStockToShopwiredUseCase::class)]
#[CoversClass(SyncFullStockToShopwiredUseCase::class)]
#[CoversClass(EloquentProductStockRepository::class)]
#[CoversClass(StockClient::class)]
final class RefusedStockPushCapTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsShopwiredProductSkus;

    private const string SKU = 'STOCK-CAP-REFUSED';

    private const int LOCAL_STOCK = 5;

    private const int OTHER_STOCK = 6;

    private int $nextShopwiredExternalId = 2_147_480_401;

    private int $pushes = 0;

    /** @var list<array<array-key, mixed>> */
    private array $dropWarnings = [];

    private InMemoryLinnworks $linnworks;

    private ShopwiredTransportInterface&MockInterface $transport;

    private LoggerInterface&MockInterface $logger;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->product(self::SKU, 'Refused by ShopWired');
        $this->linnworks = new InMemoryLinnworks(new DateTimeImmutable('-30 minutes'));
        $this->transport = Mockery::mock(ShopwiredTransportInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing();
        $this->logger->shouldReceive('warning')->andReturnUsing(function (string $message, array $context): void {
            if (\array_key_exists('skus', $context)) {
                $this->dropWarnings[] = $context;
            }
        });
    }

    #[Test]
    #[TestWith([true], 'full sync')]
    #[TestWith([false], 'changes sync')]
    public function a_sku_refused_five_times_is_no_longer_pushed_when_the_numbers_match(bool $full): void
    {
        $this->leaveMarkedWithMatchingNumbers($full, self::refusal());
        $this->syncTimes(4, $full, self::refusal());
        self::assertSame(5, $this->pushes);

        $this->syncTimes(1, $full, self::acceptance());

        self::assertSame(5, $this->pushes);
    }

    #[Test]
    #[TestWith([true], 'full sync')]
    #[TestWith([false], 'changes sync')]
    public function dropping_a_mark_logs_a_warning_with_the_sku(bool $full): void
    {
        $this->leaveMarkedWithMatchingNumbers($full, self::refusal());
        $this->syncTimes(3, $full, self::refusal());
        self::assertSame([], $this->dropWarnings);

        $this->syncTimes(2, $full, self::refusal());

        self::assertSame([['skus' => [self::SKU], 'refused_pushes' => 5]], $this->dropWarnings);
    }

    #[Test]
    #[TestWith([true], 'full sync')]
    #[TestWith([false], 'changes sync')]
    public function a_sku_with_a_lost_reply_is_pushed_until_it_is_confirmed(bool $full): void
    {
        $this->leaveMarkedWithMatchingNumbers($full, self::lostReply());
        $this->syncTimes(6, $full, self::refusal());

        $this->syncTimes(1, $full, self::acceptance());
        self::assertSame(8, $this->pushes);
        self::assertSame([], $this->dropWarnings);

        $this->syncTimes(1, $full, self::acceptance());
        self::assertSame(8, $this->pushes);
    }

    #[Test]
    public function an_unreadable_reply_to_one_batch_does_not_hide_the_refusal_of_another(): void
    {
        $skus = \array_map(static fn(int $number): string => \sprintf('STOCK-CAP-BATCH-%02d', $number), \range(1, 16));
        foreach ($skus as $sku) {
            $this->product($sku, $sku);
            $this->linnworks->setStock($sku, self::OTHER_STOCK);
        }
        $reply = new PoolPostResult(
            ['batch_1' => new Response(new PsrResponse(200, [], '<html>'))],
            [new InvalidApiRequestException('Shopwired', 'Refused')],
            ['batch_0'],
        );

        $this->syncTimes(1, true, $reply);

        self::assertSame(
            [15 => 1, 1 => 0],
            DB::table('shopwired.unconfirmed_stock_pushes')->where('sku', 'like', 'STOCK-CAP-BATCH-%')
                ->selectRaw('refusals, count(*) AS skus')->groupBy('refusals')->orderByDesc('refusals')->pluck('refusals', 'skus')->all(),
        );
    }

    private function leaveMarkedWithMatchingNumbers(bool $full, PoolPostResult $firstReply): void
    {
        $this->linnworks->setStock(self::SKU, self::OTHER_STOCK);
        $this->syncTimes(1, $full, $firstReply);
        $this->linnworks->setStock(self::SKU, self::LOCAL_STOCK);
    }

    private function syncTimes(int $times, bool $full, PoolPostResult $reply): void
    {
        $this->transport->shouldReceive('poolPost')->andReturnUsing(function () use ($reply): PoolPostResult {
            $this->pushes++;

            return $reply;
        })->byDefault();

        for ($i = 0; $i < $times; $i++) {
            try {
                $this->sync($full);
            } catch (AbstractApiException $failure) {
                self::assertSame($reply->transportFailures[0] ?? null, $failure);
            }
        }
    }

    private function sync(bool $full): void
    {
        $repository = $this->app->make(ProductStockRepositoryInterface::class);
        $client = new StockClient($this->transport);
        $lock = new FreeLock();

        $full
            ? new SyncFullStockToShopwiredUseCase($this->linnworks, $repository, $client, $lock, $this->logger)->execute()
            : new SyncDeltaStockToShopwiredUseCase($this->linnworks, $repository, new InMemorySyncCursor(), $client, $lock, $this->logger)->execute();
    }

    private static function refusal(): PoolPostResult
    {
        return new PoolPostResult([], [new InvalidApiRequestException('Shopwired', 'Refused')], ['batch_0']);
    }

    private static function lostReply(): PoolPostResult
    {
        return new PoolPostResult([], [new ExternalServiceUnavailableException('Shopwired')]);
    }

    private static function acceptance(): PoolPostResult
    {
        return new PoolPostResult(['batch_0' => new Response(new PsrResponse(200, [], '{"updated":1}'))]);
    }
}
