<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Infrastructure\Shopwired\Enums\ShopwiredTraffic;
use App\Infrastructure\Shopwired\RetryStrategy;
use App\Infrastructure\Shopwired\ShopwiredConfig;
use App\Infrastructure\Shopwired\ShopwiredErrorHandler;
use App\Infrastructure\Shopwired\ShopwiredHttpTransport;
use App\Infrastructure\Support\TransientLogThrottle;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RedisException;
use Tests\Support\Shopwired\ScriptedLimiterRedis;
use Tests\TestCase;

#[CoversClass(ShopwiredHttpTransport::class)]
final class ShopwiredTransportLimiterTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
    }

    #[Override]
    protected function tearDown(): void
    {
        Sleep::fake(false);
        parent::tearDown();
    }

    #[Test]
    #[DataProvider('verbs')]
    public function each_request_takes_one_slot(string $verb): void
    {
        Http::fake(['*' => Http::response([])]);
        $redis = new ScriptedLimiterRedis();

        self::transport($redis)->{$verb}('products');

        Http::assertSentCount(1);
        $this->assertSame(1, $redis->asked);
    }

    #[Test]
    #[DataProvider('verbs')]
    public function each_retry_attempt_takes_its_own_slot(string $verb): void
    {
        Http::fake(['*' => Http::sequence()->push([], 500)->push([], 429)->push([])]);
        $redis = new ScriptedLimiterRedis();

        self::transport($redis)->{$verb}('products');

        Http::assertSentCount(3);
        $this->assertSame(3, $redis->asked);
    }

    /** @return array<string, array{string}> */
    public static function verbs(): array
    {
        return ['GET' => ['get'], 'POST' => ['post'], 'PUT' => ['put']];
    }

    #[Test]
    public function an_attempt_that_never_connected_still_took_its_slot(): void
    {
        Http::fake(static fn() => throw new ConnectionException('Connection refused'));
        $redis = new ScriptedLimiterRedis();

        try {
            self::transport($redis)->get('products', strategy: RetryStrategy::Urgent);
            $this->fail('The request did not fail.');
        } catch (ExternalServiceUnavailableException) {
            $this->assertSame(RetryStrategy::Urgent->times(), $redis->asked);
        }
    }

    #[Test]
    public function a_pool_takes_one_slot_per_request_and_returns_every_response(): void
    {
        Http::fake(['*' => Http::response(['updated' => 1])]);
        $redis = new ScriptedLimiterRedis();
        $requests = self::poolRequests(30);

        $result = self::transport($redis)->poolPost($requests);

        $this->assertSame(30, $redis->asked);
        $this->assertSame(\array_keys($requests), \array_keys($result->responses));
        $this->assertSame([], $result->transportFailures);
    }

    #[Test]
    public function a_refused_request_is_not_sent_or_retried(): void
    {
        Http::fake(['*' => Http::response([])]);
        $redis = new ScriptedLimiterRedis([new RedisException('gone')]);

        try {
            self::transport($redis)->post('products');
            $this->fail('The request was sent without a slot.');
        } catch (ExternalServiceUnavailableException) {
            Http::assertNothingSent();
            $this->assertSame(1, $redis->asked);
        }
    }

    #[Test]
    public function a_refused_pool_request_fails_alone(): void
    {
        Http::fake(['*' => Http::response([])]);
        $redis = new ScriptedLimiterRedis([0, new RedisException('gone'), 0]);

        $result = self::transport($redis)->poolPost(self::poolRequests(3));

        $this->assertSame(['batch_0', 'batch_2'], \array_keys($result->responses));
        $this->assertCount(1, $result->transportFailures);
        $this->assertInstanceOf(ExternalServiceUnavailableException::class, $result->transportFailures[0]);
        $this->assertSame(['batch_1'], $result->refusedKeys);
        Http::assertSentCount(2);
    }

    #[Test]
    public function a_pool_request_that_got_no_slot_says_when_to_retry(): void
    {
        Http::fake(['*' => Http::response([])]);
        $redis = new ScriptedLimiterRedis([10_000, 10_000]);

        $failure = self::transport($redis)->poolPost(self::poolRequests(1))->transportFailures[0];

        $this->assertInstanceOf(ExternalServiceUnavailableException::class, $failure);
        $this->assertSame(10, $failure->retryAfter);
    }

    /** @return array<string, array{endpoint: string, data: array<string, mixed>}> */
    private static function poolRequests(int $count): array
    {
        $requests = [];
        for ($i = 0; $i < $count; ++$i) {
            $requests["batch_{$i}"] = ['endpoint' => 'stock', 'data' => ['items' => []]];
        }

        return $requests;
    }

    private static function transport(ScriptedLimiterRedis $redis): ShopwiredHttpTransport
    {
        return new ShopwiredHttpTransport(
            new ShopwiredConfig('test-api-key', 'test-api-secret'),
            new ShopwiredErrorHandler(\app(TransientLogThrottle::class)),
            $redis->asLimiter(),
            ShopwiredTraffic::Background,
        );
    }
}
