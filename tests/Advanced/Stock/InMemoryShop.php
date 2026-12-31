<?php

declare(strict_types=1);

namespace Tests\Advanced\Stock;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use App\Infrastructure\Shopwired\PoolPostResult;
use App\Infrastructure\Shopwired\RetryStrategy;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Response;
use LogicException;

/**
 * ShopWired's own stock, behind the transport the real StockClient posts to.
 */
final class InMemoryShop implements ShopwiredTransportInterface
{
    /** @var list<PushReply> one per batch of the next push; a batch past the end is accepted */
    private array $replies = [];

    private bool $workerDiesAfterPush = false;

    /**
     * @param array<string, int> $stock
     */
    public function __construct(
        private array $stock,
    ) {}

    /**
     * @param list<PushReply> $replies
     */
    public function prepareNextPush(array $replies, bool $workerDies): void
    {
        $this->replies = $replies;
        $this->workerDiesAfterPush = $workerDies;
    }

    /**
     * @return array<string, int>
     */
    public function stock(): array
    {
        return $this->stock;
    }

    /**
     * @param array<string, array{endpoint: string, data: array<string, mixed>}> $requests
     */
    public function poolPost(array $requests): PoolPostResult
    {
        $responses = [];
        $failures = [];
        $refusedKeys = [];

        foreach (\array_keys($requests) as $index => $key) {
            /** @var list<array{sku: string, quantity: int}> $items */
            $items = $requests[$key]['data']['items'] ?? [];
            $reply = $this->replies[$index] ?? PushReply::Accepted;

            if ($reply->reachesShop()) {
                $this->stock = [...$this->stock, ...\array_column($items, 'quantity', 'sku')];
            }

            match ($reply) {
                PushReply::Accepted => $responses[$key] = self::response(\json_encode(['updated' => \count($items)], JSON_THROW_ON_ERROR)),
                PushReply::AppliedReplyUnreadable => $responses[$key] = self::response('<html>'),
                PushReply::Refused, PushReply::AppliedReplyLost => $failures[] = new ExternalServiceUnavailableException('Shopwired'),
            };

            if ($reply === PushReply::Refused) {
                $refusedKeys[] = $key;
            }
        }

        if ($this->workerDiesAfterPush) {
            throw new WorkerDiedException();
        }

        return new PoolPostResult($responses, $failures, $refusedKeys);
    }

    public function get(string $endpoint, array $query = [], bool $retry = true, RetryStrategy $strategy = RetryStrategy::Background): Response
    {
        throw self::unused();
    }

    public function post(string $endpoint, array $data = [], bool $retry = true, RetryStrategy $strategy = RetryStrategy::Background): Response
    {
        throw self::unused();
    }

    public function put(string $endpoint, array $data = [], bool $retry = true, RetryStrategy $strategy = RetryStrategy::Background): Response
    {
        throw self::unused();
    }

    public function delete(string $endpoint, bool $retry = true, RetryStrategy $strategy = RetryStrategy::Background): Response
    {
        throw self::unused();
    }

    public function getResource(string $resourceType, int|string $id, string $endpoint, array $query = []): Response
    {
        throw self::unused();
    }

    private static function response(string $body): Response
    {
        return new Response(new PsrResponse(200, [], $body));
    }

    private static function unused(): LogicException
    {
        return new LogicException('A stock push only posts batches');
    }
}
