<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Infrastructure\Shopwired\Enums\ShopwiredLogLevel;
use App\Infrastructure\Shopwired\Enums\ShopwiredTraffic;
use App\Infrastructure\Shopwired\LoggingShopwiredTransport;
use App\Infrastructure\Shopwired\ShopwiredConfig;
use App\Infrastructure\Shopwired\ShopwiredErrorHandler;
use App\Infrastructure\Shopwired\ShopwiredHttpTransport;
use App\Infrastructure\Support\TransientLogThrottle;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\Shopwired\ScriptedLimiterRedis;
use Tests\TestCase;

#[CoversClass(ShopwiredErrorHandler::class)]
#[CoversClass(ShopwiredHttpTransport::class)]
#[CoversClass(LoggingShopwiredTransport::class)]
final class ShopwiredRequestBodyLogTest extends TestCase
{
    private const array CUSTOMER = [
        'email' => 'jo@example.test',
        'addressLine1' => '1 High Street',
        'tradeGroupId' => 4,
    ];

    private const string REDACTED_CUSTOMER = '{"email":"[REDACTED]","addressLine1":"[REDACTED]","tradeGroupId":4}';

    #[Test]
    #[TestWith([400])]
    #[TestWith([414])]
    #[TestWith([422])]
    public function shopwired_refusal_logs_the_redacted_request(int $status): void
    {
        $log = Log::spy();
        Http::fake(['*' => Http::response(['message' => 'Unknown trade group'], $status)]);

        try {
            self::transport()->put('customers/12', self::CUSTOMER);
            self::fail('The refusal was not reported.');
        } catch (InvalidApiRequestException) {
            $log->shouldHaveReceived('error')->once()->withArgs(
                static fn(string $message, array $context): bool => $message === 'Shopwired API invalid request'
                    && $context['request_body'] === self::REDACTED_CUSTOMER,
            );
        }
    }

    #[Test]
    public function a_refused_pool_request_logs_its_own_body(): void
    {
        $log = Log::spy();
        Http::fake([
            '*/first' => Http::response([], 200),
            '*/second' => Http::response([], 422),
        ]);

        self::transport()->poolPost([
            'a' => ['endpoint' => 'first', 'data' => ['sku' => 'A']],
            'b' => ['endpoint' => 'second', 'data' => ['sku' => 'B', 'email' => 'jo@example.test']],
        ]);

        $log->shouldHaveReceived('error')->withArgs(
            static fn(string $message, array $context): bool => ($context['request_body'] ?? null) === '{"sku":"B","email":"[REDACTED]"}',
        )->once();
    }

    #[Test]
    public function a_successful_request_logs_no_body(): void
    {
        $log = Log::spy();
        Http::fake(['*' => Http::response(['id' => 12], 200)]);

        self::transport()->put('customers/12', self::CUSTOMER);

        $log->shouldNotHaveReceived('error');
        $log->shouldNotHaveReceived('warning');
    }

    #[Test]
    public function the_debug_logger_redacts_both_bodies(): void
    {
        $log = Log::spy();
        Http::fake(['*' => Http::response(self::CUSTOMER, 200)]);

        new LoggingShopwiredTransport(self::transport(), ShopwiredLogLevel::Debug)->put('customers/12', self::CUSTOMER);

        foreach (['Shopwired API request', 'Shopwired API response'] as $expected) {
            $log->shouldHaveReceived('debug')->withArgs(
                static fn(string $message, array $context): bool => $message === $expected
                    && $context['body'] === self::REDACTED_CUSTOMER,
            )->once();
        }
    }

    private static function transport(): ShopwiredHttpTransport
    {
        return new ShopwiredHttpTransport(
            new ShopwiredConfig(apiKey: 'key', apiSecret: 'secret'),
            new ShopwiredErrorHandler(\app(TransientLogThrottle::class)),
            ScriptedLimiterRedis::limiter(),
            ShopwiredTraffic::Background,
        );
    }
}
