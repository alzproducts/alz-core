<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Clients;

use App\Application\Contracts\Shopwired\StockClientInterface;
use App\Application\Results\StockUpdateResult;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Inventory\ValueObjects\ItemStockLevel;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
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
     * @throws InvalidApiResponseException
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
        $poolResult = $this->transport->poolPost($requests);

        /** @var list<ItemStockLevel> $pushed */
        $pushed = [];

        foreach ($batches as $index => $batch) {
            $response = $poolResult->responses["batch_{$index}"] ?? null;

            if ($response !== null) {
                self::validateUpdatedResponse($response->json());
                \array_push($pushed, ...$batch);
            }
        }

        return new StockUpdateResult(
            pushed: $pushed,
            transportFailures: $poolResult->transportFailures,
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
