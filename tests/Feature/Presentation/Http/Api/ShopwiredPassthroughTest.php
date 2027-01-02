<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Api;

use App\Infrastructure\Shopwired\Clients\ShopwiredPassthroughClient;
use App\Infrastructure\Shopwired\ShopwiredRateLimiter;
use App\Presentation\Http\Shopwired\Passthrough\Controllers\ShopwiredPassthroughController;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RedisException;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Shopwired\ScriptedLimiterRedis;
use Tests\TestCase;
use Throwable;

#[CoversClass(ShopwiredPassthroughController::class)]
#[CoversClass(ShopwiredPassthroughClient::class)]
final class ShopwiredPassthroughTest extends TestCase
{
    private const string BEARER = 'fake-alz-connect-bearer';

    private const string CLIENT_IP = '203.0.113.10';

    private const string UPSTREAM = 'https://shopwired.test/v1';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        \config([
            'shopwired.api_key' => 'own-key',
            'shopwired.api_secret' => 'own-secret',
            'shopwired.base_url' => self::UPSTREAM,
            'service-callers.alz_connect' => ['token_sha256' => \hash('sha256', self::BEARER), 'allowed_ips' => self::CLIENT_IP],
        ]);
        $this->scriptLimiter();
    }

    #[Test]
    #[DataProvider('forwardedRequests')]
    public function it_forwards_the_request_unchanged(string $method, string $target, string $body): void
    {
        Http::fake(['*' => Http::response([])]);

        $this->send($method, $target, $body)->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(static fn(Request $request): bool => $request->method() === $method
            && $request->url() === self::UPSTREAM . '/' . $target
            && $request->body() === $body
            && $request->header('Content-Type') === ['application/vnd.test+json']);
    }

    /** @return array<string, array{string, string, string}> */
    public static function forwardedRequests(): array
    {
        $body = '{"name":"  padded  ","note":"","price":1.50,"path":"a\/b"}';

        return [
            'GET' => ['GET', 'orders?sort=-id&count=5&b=2&a=1&empty=&q=a+b%20c&x%5b%5d=1&x%5b%5d=2', ''],
            'GET with an encoded slash' => ['GET', 'products/sku/A%2FB%20C', ''],
            'POST' => ['POST', 'orders/123/comments?notify=1&a=0', $body],
            'PUT' => ['PUT', 'products/9?z=1&a=2', $body],
            'DELETE' => ['DELETE', 'webhooks/7?force=1&a=2', $body],
        ];
    }

    #[Test]
    public function it_sends_no_content_type_when_the_caller_sent_none(): void
    {
        Http::fake(['*' => Http::response([])]);

        $this->send('GET', 'business', contentType: null)->assertOk();

        Http::assertSent(static fn(Request $request): bool => !$request->hasHeader('Content-Type'));
    }

    #[Test]
    public function it_logs_in_to_shopwired_as_alz_core(): void
    {
        Http::fake(['*' => Http::response([])]);

        $this->send('GET', 'business')->assertOk();

        Http::assertSent(static fn(Request $request): bool => $request->header('Authorization') === ['Basic ' . \base64_encode('own-key:own-secret')]
            && !\str_contains((string) \json_encode($request->headers()), self::BEARER));
    }

    #[Test]
    #[DataProvider('upstreamResponses')]
    public function it_relays_the_upstream_response_from_one_call(int $status, string $body, ?string $contentType): void
    {
        Http::fake(['*' => Http::response($body, $status, \array_filter([
            'Content-Type' => $contentType,
            'X-Rate-Limit-Limit' => '40',
            'X-Rate-Limit-Remaining' => '39',
            'Retry-After' => '7',
            'X-Internal' => 'hidden',
        ]))]);

        $response = $this->send('POST', 'orders', '{}');

        $response->assertStatus($status);
        $this->assertSame($body, $response->getContent());
        $this->assertSame($contentType, $response->headers->get('Content-Type'));
        $response->assertHeader('X-Rate-Limit-Limit', '40')
            ->assertHeader('X-Rate-Limit-Remaining', '39')
            ->assertHeader('Retry-After', '7')
            ->assertHeaderMissing('X-Internal');
        Http::assertSentCount(1);
    }

    /** @return array<string, array{int, string, string|null}> */
    public static function upstreamResponses(): array
    {
        return [
            '200' => [200, '{"id": 1, "price": 1.50}', 'application/json; charset=utf-8'],
            '204' => [204, '', null],
            '302, not followed' => [302, '', 'text/plain; charset=utf-8'],
            '404' => [404, '{"message":"Not found"}', 'application/json'],
            '422' => [422, '{"errors":[]}', 'application/problem+json'],
            '500' => [500, '<h1>Error</h1>', 'text/html; charset=iso-8859-1'],
        ];
    }

    #[Test]
    #[DataProvider('failingStatuses')]
    public function a_failing_upstream_response_leads_to_one_upstream_call(int $status): void
    {
        Http::fake(['*' => Http::response([], $status)]);

        $this->send('GET', 'orders')->assertStatus($status);

        Http::assertSentCount(1);
    }

    /** @return array<string, array{int}> */
    public static function failingStatuses(): array
    {
        return ['429' => [429], '500' => [500], '503' => [503]];
    }

    #[Test]
    #[DataProvider('writeMethods')]
    public function an_upstream_503_to_a_write_answers_504_so_the_caller_does_not_repeat_it(string $method): void
    {
        Http::fake(['*' => Http::response([], 503)]);

        $this->send($method, 'orders', '{}')->assertStatus(504);

        Http::assertSentCount(1);
    }

    /** @return array<string, array{string}> */
    public static function writeMethods(): array
    {
        return ['POST' => ['POST'], 'PUT' => ['PUT'], 'DELETE' => ['DELETE']];
    }

    #[Test]
    #[DataProvider('refusedTokens')]
    public function it_refuses_a_missing_or_wrong_token(?string $token): void
    {
        Http::fake();

        $this->send('GET', 'orders', token: $token)->assertUnauthorized();

        Http::assertNothingSent();
    }

    /** @return array<string, array{string|null}> */
    public static function refusedTokens(): array
    {
        return ['missing' => [null], 'wrong' => ['wrong']];
    }

    #[Test]
    public function it_refuses_an_ip_outside_the_allowlist(): void
    {
        Http::fake();

        $this->send('GET', 'orders', clientIp: '198.51.100.20')->assertForbidden();

        Http::assertNothingSent();
    }

    #[Test]
    #[DataProvider('refusedPaths')]
    public function it_refuses_a_path_that_could_leave_the_shopwired_api(string $path): void
    {
        Http::fake();

        $this->send('GET', $path)->assertBadRequest();

        Http::assertNothingSent();
    }

    /** @return array<string, array{string}> */
    public static function refusedPaths(): array
    {
        return [
            'parent folder' => ['orders/../../admin'],
            'encoded dots' => ['orders/%2e%2E/admin'],
            'twice-encoded dots' => ['orders/%252e%252e/admin'],
            'absolute URL' => ['https://evil.test/orders'],
            'encoded absolute URL' => ['https%3A%2F%2Fevil.test/orders'],
            'protocol-relative URL' => ['/evil.test/orders'],
            'backslashes' => ['%5C%5Cevil.test/orders'],
        ];
    }

    #[Test]
    #[DataProvider('refundPaths')]
    public function it_refuses_to_create_a_refund(string $path): void
    {
        Http::fake();

        $this->send('POST', $path, '{"amount":10.00,"comment":"Refund"}')->assertBadRequest();

        Http::assertNothingSent();
    }

    /** @return array<string, array{string}> */
    public static function refundPaths(): array
    {
        return [
            'plain' => ['orders/123/refunds'],
            'with a query' => ['orders/123/refunds?notify=1'],
            'trailing slash' => ['orders/123/refunds/'],
            'doubled slash' => ['orders//123/refunds'],
            'dot segment' => ['orders/./123/refunds'],
            'encoded query mark' => ['orders/123/refunds%3Fa=1'],
            'upper case' => ['Orders/123/Refunds'],
            'encoded' => ['orders/123/%72efunds'],
            'encoded slash' => ['orders%2F123%2Frefunds'],
            'twice encoded' => ['orders/123/%2572efunds'],
            'encoded trailing space' => ['orders/123/refunds%20'],
        ];
    }

    #[Test]
    public function it_still_forwards_a_read_of_an_orders_refunds(): void
    {
        Http::fake(['*' => Http::response([])]);

        $this->send('GET', 'orders/123/refunds')->assertOk();

        Http::assertSentCount(1);
    }

    #[Test]
    #[DataProvider('windowWaits')]
    public function it_answers_429_at_once_when_no_slot_is_free(int $nextWindowMs, string $retryAfter): void
    {
        Http::fake();
        $this->scriptLimiter($nextWindowMs);

        $this->send('GET', 'orders')->assertTooManyRequests()->assertHeader('Retry-After', $retryAfter);

        Http::assertNothingSent();
    }

    /** @return array<string, array{int, string}> */
    public static function windowWaits(): array
    {
        return [
            'rounded up' => [3_001, '4'],
            'whole' => [10_000, '10'],
            'at least 1' => [1, '1'],
        ];
    }

    #[Test]
    public function an_upstream_429_without_retry_after_is_relayed_with_one(): void
    {
        Http::fake(['*' => Http::response('{"message":"Slow down"}', 429, ['Content-Type' => 'application/json'])]);

        $response = $this->send('GET', 'orders')->assertTooManyRequests()->assertHeader('Retry-After', '10');

        $this->assertSame('{"message":"Slow down"}', $response->getContent());
    }

    #[Test]
    public function a_post_whose_connection_times_out_answers_504(): void
    {
        $calls = 0;
        Http::fake(static function () use (&$calls): never {
            ++$calls;

            throw new ConnectionException('cURL error 28: Operation timed out');
        });

        $this->send('POST', 'orders', '{}')->assertStatus(504);

        $this->assertSame(1, $calls);
    }

    #[Test]
    public function a_redis_failure_in_the_limiter_answers_503(): void
    {
        Http::fake();
        $this->scriptLimiter(new RedisException('Connection refused'));

        $this->send('POST', 'orders', '{}')->assertServiceUnavailable();

        Http::assertNothingSent();
    }

    #[Test]
    #[DataProvider('loggedOutcomes')]
    public function its_log_record_holds_no_query_string_or_body(?Throwable $failure, int $status): void
    {
        $records = [];
        Log::listen(static function (MessageLogged $record) use (&$records): void {
            $records[] = $record;
        });
        Http::fake(static fn() => $failure === null ? Http::response('{"reply":"secret-reply"}', $status) : throw $failure);

        $this->send('POST', 'orders/5?email=secret-query', '{"name":"secret-body"}')->assertStatus($status);

        $this->assertCount(1, $records);
        $this->assertSame(['method', 'path', 'status', 'duration_ms'], \array_keys($records[0]->context));
        $this->assertSame(['POST', 'orders/5', $status], \array_slice(\array_values($records[0]->context), 0, 3));
        $this->assertStringNotContainsString('secret', $records[0]->message . \json_encode($records[0]->context, \JSON_THROW_ON_ERROR));
    }

    /** @return array<string, array{Throwable|null, int}> */
    public static function loggedOutcomes(): array
    {
        return [
            'answered' => [null, 200],
            'failed upstream' => [null, 500],
            'timed out' => [new ConnectionException('Timed out for https://shopwired.test/v1/orders/5?email=secret-query'), 504],
        ];
    }

    private function scriptLimiter(int|Throwable ...$answers): void
    {
        $this->app->instance(ShopwiredRateLimiter::class, ScriptedLimiterRedis::limiter(\array_values($answers)));
    }

    /** @return TestResponse<Response> */
    private function send(
        string $method,
        string $target,
        string $body = '',
        ?string $contentType = 'application/vnd.test+json',
        ?string $token = self::BEARER,
        string $clientIp = self::CLIENT_IP,
    ): TestResponse {
        $server = ['REMOTE_ADDR' => $clientIp, 'CONTENT_TYPE' => $contentType];

        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
        }

        return $this->call($method, '/api/shopwired/' . $target, [], [], [], \array_filter($server), $body);
    }
}
