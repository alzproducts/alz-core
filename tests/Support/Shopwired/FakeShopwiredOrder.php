<?php

declare(strict_types=1);

namespace Tests\Support\Shopwired;

use App\Infrastructure\Shopwired\ShopwiredRateLimiter;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Unit\Infrastructure\Shopwired\Fixtures\ShopwiredOrderPayload;

/**
 * One ShopWired order behind the HTTP client. Its total is £120.
 */
final class FakeShopwiredOrder
{
    public string $paymentMethod = 'PayPal';

    public string $created = '2026-12-20T10:00:00+00:00';

    public string $statusName = 'Paid';

    /** @var list<array{id: int, created: string, name: string, value: float}> */
    public array $refunds = [];

    /** @var list<array<array-key, mixed>> the body of each refund POST that reached ShopWired */
    public array $refundPosts = [];

    /** @var list<array<array-key, mixed>> the body of each status POST that reached ShopWired */
    public array $statusPosts = [];

    public int $reads = 0;

    /** The status a refund POST answers with, or null for a connection that times out. */
    public ?int $refundAnswer = 201;

    /** True when ShopWired makes the refund whatever it answers. */
    public bool $makesRefund = true;

    public int $readAnswer = 200;

    private int $nextRefundId = 5001;

    private function __construct(
        private readonly int $externalId,
    ) {}

    public static function install(int $externalId): self
    {
        $order = new self($externalId);
        Http::fake($order->answer(...));
        Http::preventStrayRequests();
        \app()->instance(ShopwiredRateLimiter::class, ScriptedLimiterRedis::limiter());
        \config(['shopwired.api_key' => 'test-key', 'shopwired.api_secret' => 'test-secret', 'shopwired.base_url' => null]);

        return $order;
    }

    public function addRefund(float $amount, string $name): int
    {
        $id = $this->nextRefundId++;
        $this->refunds[] = ['id' => $id, 'created' => '2026-12-21T10:00:00+00:00', 'name' => $name, 'value' => $amount];

        return $id;
    }

    /**
     * @throws ConnectionException
     */
    private function answer(Request $request): ?PromiseInterface
    {
        $path = (string) \parse_url($request->url(), \PHP_URL_PATH);

        return match (true) {
            \str_ends_with($path, "/orders/{$this->externalId}/refunds") => $this->refund($request->data()),
            \str_ends_with($path, "/orders/{$this->externalId}/status") => $this->status($request->data()),
            \str_ends_with($path, "/orders/{$this->externalId}") => $this->read(),
            default => null,
        };
    }

    /**
     * @param array<array-key, mixed> $body
     *
     * @throws ConnectionException
     */
    private function refund(array $body): PromiseInterface
    {
        $this->refundPosts[] = $body;
        $id = $this->makesRefund && \is_numeric($body['amount']) && \is_string($body['comment'])
            ? $this->addRefund((float) $body['amount'], $body['comment'])
            : null;

        return $this->refundAnswer === null
            ? throw new ConnectionException('Operation timed out')
            : Http::response(['id' => $id], $this->refundAnswer);
    }

    /**
     * @param array<array-key, mixed> $body
     */
    private function status(array $body): PromiseInterface
    {
        $this->statusPosts[] = $body;

        return Http::response([]);
    }

    private function read(): PromiseInterface
    {
        ++$this->reads;

        return Http::response([
            ...ShopwiredOrderPayload::order($this->externalId, $this->paymentMethod, $this->created),
            'status' => ['id' => 1, 'name' => $this->statusName, 'type' => 'paid', 'sort_order' => 1],
            'refunds' => $this->refunds,
        ], $this->readAnswer);
    }
}
