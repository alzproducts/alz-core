<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Clients;

use App\Application\Contracts\Shopwired\StockClientInterface;
use App\Application\Results\StockUpdateResult;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Inventory\ValueObjects\ItemStockLevel;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use App\Infrastructure\Shopwired\PoolPostResult;
use App\Infrastructure\Shopwired\ShopwiredRequestBuilderTrait;
use App\Infrastructure\Shopwired\ShopwiredResponseParserTrait;

/**
 * @see https://shopwired.readme.io/reference/stock
 */
final readonly class StockClient implements StockClientInterface
{
    use ShopwiredRequestBuilderTrait;
    use ShopwiredResponseParserTrait;

    private const string ENDPOINT_STOCK = 'stock';

    private const int SHOPWIRED_MAX_ITEMS_PER_REQUEST = 15;

    public function __construct(
        private ShopwiredTransportInterface $transport,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @param list<ItemStockLevel> $items
     *
     * @throws ExternalServiceUnavailableException
     */
    public function updateStockQuantity(array $items): StockUpdateResult
    {
        if ($items === []) {
            return StockUpdateResult::empty();
        }

        /** @var list<list<ItemStockLevel>> $batches */
        $batches = \array_chunk($items, self::SHOPWIRED_MAX_ITEMS_PER_REQUEST);
        $requests = self::buildPoolRequests($batches, self::ENDPOINT_STOCK, self::formatBatchData(...));

        return self::readReplies($batches, $this->transport->poolPost($requests));
    }

    /**
     * @param list<list<ItemStockLevel>> $batches
     */
    private static function readReplies(array $batches, PoolPostResult $poolResult): StockUpdateResult
    {
        /** @var list<ItemStockLevel> $pushed */
        $pushed = [];
        $failures = $poolResult->transportFailures;

        foreach ($batches as $index => $batch) {
            $response = $poolResult->responses["batch_{$index}"] ?? null;

            if ($response !== null) {
                try {
                    self::validateUpdatedResponse($response->json());
                    \array_push($pushed, ...$batch);
                } catch (InvalidApiResponseException $e) {
                    $failures[] = $e;
                }
            }
        }

        return new StockUpdateResult(
            pushed: $pushed,
            transportFailures: $failures,
            refused: self::itemsOfRefusedBatches($batches, $poolResult->refusedKeys),
        );
    }

    /**
     * @param list<list<ItemStockLevel>> $batches
     * @param list<string> $refusedKeys
     *
     * @return list<ItemStockLevel>
     */
    private static function itemsOfRefusedBatches(array $batches, array $refusedKeys): array
    {
        $refused = [];

        foreach ($batches as $index => $batch) {
            if (\in_array("batch_{$index}", $refusedKeys, true)) {
                \array_push($refused, ...$batch);
            }
        }

        return $refused;
    }

    /**
     * @param list<ItemStockLevel> $batch
     *
     * @return array{items: list<array{sku: string, quantity: int}>}
     */
    private static function formatBatchData(array $batch): array
    {
        return [
            'items' => \array_map(
                static fn(ItemStockLevel $item): array => [
                    'sku' => $item->sku->value,
                    'quantity' => $item->quantity,
                ],
                $batch,
            ),
        ];
    }
}
