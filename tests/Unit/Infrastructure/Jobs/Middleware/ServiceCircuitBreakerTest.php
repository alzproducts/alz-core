<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Jobs\Middleware;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Api\TransientApiFailure;
use App\Infrastructure\BingAds\BingAdsReportRateLimiter;
use App\Infrastructure\Database\DatabaseGateway;
use App\Infrastructure\GoogleAds\GoogleAdsReportRateLimiter;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Linnworks\SyncLinnworksSuppliersJob;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;
use App\Infrastructure\Shopwired\Enums\ShopwiredTraffic;
use App\Infrastructure\Shopwired\ShopwiredConfig;
use App\Infrastructure\Shopwired\ShopwiredErrorHandler;
use App\Infrastructure\Shopwired\ShopwiredHttpTransport;
use App\Infrastructure\Support\TransientLogThrottle;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Redis\Connection;
use Illuminate\Contracts\Redis\Factory as RedisFactory;
use Illuminate\Contracts\Redis\LimiterTimeoutException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\DeadlockException;
use Illuminate\Queue\Jobs\FakeJob;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use RuntimeException;
use Tests\Support\Shopwired\ScriptedLimiterRedis;
use Tests\TestCase;

#[CoversClass(ServiceCircuitBreaker::class)]
#[CoversClass(Vendor::class)]
#[CoversClass(ExternalServiceUnavailableException::class)]
final class ServiceCircuitBreakerTest extends TestCase
{
    private const int WINDOW_SECONDS = 300;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
        Sleep::fake();
    }

    #[Override]
    protected function tearDown(): void
    {
        Sleep::fake(false);

        parent::tearDown();
    }

    #[Test]
    public function ten_wait_replies_hold_the_vendors_jobs_for_the_wait_asked(): void
    {
        $this->failTimes(9, Vendor::Linnworks, wait: 20);
        self::assertNull($this->heldFor(Vendor::Linnworks));

        $this->failTimes(1, Vendor::Linnworks, wait: 20);

        $delay = $this->heldFor(Vendor::Linnworks);
        self::assertGreaterThanOrEqual(20, $delay);
        self::assertLessThanOrEqual(23, $delay);
        self::assertNull($this->heldFor(Vendor::Shopwired));

        $this->travel(20)->seconds();
        self::assertNull($this->heldFor(Vendor::Linnworks));
    }

    #[Test]
    public function a_hold_never_outlasts_the_five_minute_window(): void
    {
        $this->failTimes(1, Vendor::HelpScout, wait: 43200);
        $this->travel(100)->seconds();
        $this->failTimes(9, Vendor::HelpScout, wait: 43200);

        $delay = $this->heldFor(Vendor::HelpScout);
        self::assertGreaterThanOrEqual(200, $delay);
        self::assertLessThanOrEqual(203, $delay);

        $this->travel(200)->seconds();
        self::assertNull($this->heldFor(Vendor::HelpScout));
    }

    #[Test]
    public function ten_failures_without_a_wait_hold_jobs_until_the_window_ends(): void
    {
        $this->failTimes(1, Vendor::Linnworks);
        $this->travel(60)->seconds();
        $this->failTimes(9, Vendor::Linnworks);

        $delay = $this->heldFor(Vendor::Linnworks);
        self::assertGreaterThanOrEqual(self::WINDOW_SECONDS - 60, $delay);
        self::assertLessThanOrEqual(self::WINDOW_SECONDS - 57, $delay);
    }

    #[Test]
    public function our_own_retry_delay_never_shortens_a_hold(): void
    {
        for ($i = 0; $i < 10; ++$i) {
            $this->runUnderBreaker(Vendor::HelpScout, static fn(): never => throw new ExternalServiceUnavailableException(
                'HelpScout',
                60,
                new ExternalServiceUnavailableException('HelpScout'),
            ));
        }

        self::assertSame(self::WINDOW_SECONDS + 3, $this->heldFor(Vendor::HelpScout));
    }

    #[Test]
    public function a_refused_request_is_never_counted(): void
    {
        $this->runUnderBreaker(Vendor::Linnworks, static fn(): never => throw new ExternalServiceUnavailableException(
            'Linnworks',
            previous: new InvalidApiRequestException('Linnworks', 'bad price'),
        ));

        self::assertSame(0, self::failures(Vendor::Linnworks));
    }

    #[Test]
    public function a_failure_after_a_hold_ends_starts_the_next_one_until_the_window_ends(): void
    {
        $this->failTimes(10, Vendor::Linnworks, wait: 20);
        $this->travel(20)->seconds();

        $this->failTimes(1, Vendor::Linnworks, wait: 30);
        self::assertSame(33, $this->heldFor(Vendor::Linnworks));

        $this->travel(self::WINDOW_SECONDS - 20)->seconds();
        $this->failTimes(1, Vendor::Linnworks, wait: 30);
        self::assertNull($this->heldFor(Vendor::Linnworks));
    }

    #[Test]
    public function a_job_already_running_when_a_hold_starts_does_not_move_its_end(): void
    {
        $this->failTimes(9, Vendor::Linnworks, wait: 20);

        $this->runUnderBreaker(Vendor::Linnworks, function (): never {
            $this->failTimes(1, Vendor::Linnworks, wait: 20);

            throw new ExternalServiceUnavailableException('Linnworks');
        });

        self::assertSame(23, $this->heldFor(Vendor::Linnworks));
    }

    #[Test]
    public function starting_a_hold_logs_the_vendor_and_its_length(): void
    {
        $log = Log::spy();

        $this->failTimes(9, Vendor::Shopwired, wait: 20);
        $log->shouldNotHaveReceived('warning');

        $this->failTimes(1, Vendor::Shopwired, wait: 20);
        $this->heldFor(Vendor::Shopwired);
        $this->heldFor(Vendor::Shopwired);

        $log->shouldHaveReceived('warning')
            ->with(Mockery::type('string'), ['vendor' => 'shopwired', 'hold_seconds' => 20])
            ->once();
    }

    #[Test]
    public function both_bing_ads_service_names_count_against_bing_ads(): void
    {
        $this->runUnderBreaker(Vendor::BingAds, static fn(): never => throw new ExternalServiceUnavailableException('Bing Ads'));
        $this->runUnderBreaker(Vendor::BingAds, static fn(): never => throw new ExternalServiceUnavailableException('Bing Ads REST'));

        self::assertSame(2, self::failures(Vendor::BingAds));
    }

    #[Test]
    public function a_database_failure_is_never_counted(): void
    {
        $database = new DatabaseGateway(new NullLogger(), Mockery::mock(DatabaseManager::class));

        $failure = $this->runUnderBreaker(
            Vendor::Linnworks,
            static fn(): mixed => $database->query(static fn(): never => throw new DeadlockException('deadlock detected')),
        );

        self::assertNotNull($failure?->retryAfter);
        self::assertSame(0, self::failures(Vendor::Linnworks));
    }

    #[Test]
    public function a_missing_record_is_never_counted(): void
    {
        Http::fake(['*' => Http::response([], 404)]);

        $failure = $this->runUnderBreaker(
            Vendor::Shopwired,
            static fn(): mixed => self::shopwired(new ScriptedLimiterRedis())->getResource('product', 1, 'products'),
        );

        self::assertInstanceOf(ResourceNotAvailableException::class, $failure);
        self::assertSame(0, self::failures(Vendor::Shopwired));
    }

    #[Test]
    #[DataProvider('shopwiredCalls')]
    public function a_shopwired_limiter_refusal_is_never_counted(Closure $call): void
    {
        Http::fake(['*' => Http::response([], 503)]);

        $refusal = $this->runUnderBreaker(
            Vendor::Shopwired,
            static fn(): mixed => $call(self::shopwired(new ScriptedLimiterRedis(\array_fill(0, 9, 10_000)))),
        );
        $outage = $this->runUnderBreaker(
            Vendor::Shopwired,
            static fn(): mixed => $call(self::shopwired(new ScriptedLimiterRedis())),
        );

        self::assertSame(10, $refusal?->retryAfter);
        self::assertInstanceOf(ExternalServiceUnavailableException::class, $outage);
        self::assertSame(1, self::failures(Vendor::Shopwired));
    }

    /** @return iterable<string, array{Closure(ShopwiredHttpTransport): mixed}> */
    public static function shopwiredCalls(): iterable
    {
        yield 'get' => [static fn(ShopwiredHttpTransport $transport): mixed => $transport->get('products')];
        yield 'poolPost' => [static function (ShopwiredHttpTransport $transport): never {
            throw $transport->poolPost(['batch_0' => ['endpoint' => 'stock', 'data' => ['items' => []]]])->transportFailures[0]
                ?? new RuntimeException('The pool did not fail.');
        }];
    }

    #[Test]
    #[DataProvider('reportLimiterRefusals')]
    public function an_ad_report_limiter_refusal_is_never_counted(Vendor $vendor, Closure $acquire, RuntimeException|LimiterTimeoutException $cause): void
    {
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('throttle->allow->every->block->then')->andThrow($cause);
        $redis = Mockery::mock(RedisFactory::class);
        $redis->shouldReceive('connection')->andReturn($connection);

        $refusal = $this->runUnderBreaker($vendor, static fn(): mixed => $acquire($redis));

        self::assertInstanceOf(ExternalServiceUnavailableException::class, $refusal);
        self::assertSame($cause, $refusal->getPrevious());
        self::assertContains($refusal->serviceName, $vendor->serviceNames());
        self::assertSame(0, self::failures($vendor));
    }

    /** @return iterable<string, array{Vendor, Closure(RedisFactory): void, RuntimeException|LimiterTimeoutException}> */
    public static function reportLimiterRefusals(): iterable
    {
        $google = static fn(RedisFactory $redis) => new GoogleAdsReportRateLimiter($redis)->acquire();
        $bing = static fn(RedisFactory $redis) => new BingAdsReportRateLimiter($redis)->acquire();

        yield 'Google Ads, no slot' => [Vendor::GoogleAds, $google, new LimiterTimeoutException()];
        yield 'Google Ads, Redis down' => [Vendor::GoogleAds, $google, new RuntimeException('gone')];
        yield 'Bing Ads, no slot' => [Vendor::BingAds, $bing, new LimiterTimeoutException()];
        yield 'Bing Ads, Redis down' => [Vendor::BingAds, $bing, new RuntimeException('gone')];
    }

    private static function shopwired(ScriptedLimiterRedis $redis): ShopwiredHttpTransport
    {
        return new ShopwiredHttpTransport(
            new ShopwiredConfig('test-api-key', 'test-api-secret'),
            new ShopwiredErrorHandler(\app(TransientLogThrottle::class)),
            $redis->asLimiter(),
            ShopwiredTraffic::Background,
        );
    }

    private static function failures(Vendor $vendor): int
    {
        return (int) \app(RateLimiter::class)->attempts('service_circuit_breaker:' . $vendor->value);
    }

    private function failTimes(int $times, Vendor $vendor, ?int $wait = null): void
    {
        for ($i = 0; $i < $times; ++$i) {
            $this->runUnderBreaker($vendor, static fn(): never => throw new ExternalServiceUnavailableException($vendor->serviceNames()[0], $wait));
        }
    }

    /**
     * @return int|null the seconds the vendor's next job is released for, or null when it runs
     */
    private function heldFor(Vendor $vendor): ?int
    {
        $ran = false;
        $job = new SyncLinnworksSuppliersJob()->withFakeQueueInteractions();
        self::assertInstanceOf(FakeJob::class, $job->job);

        new ServiceCircuitBreaker($vendor)->handle($job, static function () use (&$ran): void {
            $ran = true;
        });

        self::assertNotSame($ran, $job->job->isReleased());

        return $ran ? null : $job->job->releaseDelay;
    }

    /** @param Closure(): mixed $work */
    private function runUnderBreaker(Vendor $vendor, Closure $work): ?TransientApiFailure
    {
        try {
            new ServiceCircuitBreaker($vendor)->handle(new SyncLinnworksSuppliersJob(), static function () use ($work): void {
                $work();
            });
        } catch (TransientApiFailure $e) {
            return $e;
        }

        return null;
    }
}
