<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Clients;

use App\Application\Contracts\Shopwired\PriceUpdateClientInterface;
use App\Application\Shopwired\PricingUpdate\Results\PriceUpdateClientResult;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\ValueObjects\PriceUpdateItemResult;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use App\Infrastructure\Shopwired\PoolPostResult;
use App\Infrastructure\Shopwired\Responses\PriceUpdateItemResponse;
use App\Infrastructure\Shopwired\ShopwiredRequestBuilderTrait;
use App\Infrastructure\Shopwired\ShopwiredResponseParserTrait;

final readonly class PriceUpdateClient implements PriceUpdateClientInterface
{
    use ShopwiredRequestBuilderTrait;
    use ShopwiredResponseParserTrait;

    private const string ENDPOINT_PRICES = 'products/prices';

    private const int SHOPWIRED_MAX_ITEMS_PER_REQUEST = 15;

    public function __construct(
        private ShopwiredTransportInterface $transport,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @throws InvalidApiResponseException
     * @throws ExternalServiceUnavailableException
     */
    public function updatePrices(array $commands): PriceUpdateClientResult
    {
        if ($commands === []) {
            return new PriceUpdateClientResult(results: []);
        }

        /** @var list<list<UpdatePriceCommand>> $batches */
        $batches = \array_chunk($commands, self::SHOPWIRED_MAX_ITEMS_PER_REQUEST);
        $requests = self::buildPoolRequests($batches, self::ENDPOINT_PRICES, self::formatBatchData(...));
        $poolResult = $this->transport->poolPost($requests);

        return new PriceUpdateClientResult(
            results: self::collectBatchResults($batches, $poolResult),
            transportFailures: $poolResult->transportFailures,
        );
    }

    /**
     * @param list<list<UpdatePriceCommand>> $batches
     *
     * @return list<PriceUpdateItemResult>
     *
     * @throws InvalidApiResponseException
     */
    private static function collectBatchResults(array $batches, PoolPostResult $poolResult): array
    {
        /** @var list<PriceUpdateItemResult> $results */
        $results = [];

        foreach (\array_keys($batches) as $index) {
            $batchResults = self::parseBatchResponse($index, $poolResult);

            if ($batchResults !== null) {
                \array_push($results, ...$batchResults);
            }
        }

        return $results;
    }

    /**
     * @return list<PriceUpdateItemResult>|null
     *
     * @throws InvalidApiResponseException
     */
    private static function parseBatchResponse(int $index, PoolPostResult $poolResult): ?array
    {
        $key = "batch_{$index}";

        if (! \array_key_exists($key, $poolResult->responses)) {
            return null;
        }

        /** @var list<PriceUpdateItemResult> $results */
        $results = self::parseArrayToDomain(
            $poolResult->responses[$key]->json(),
            PriceUpdateItemResponse::class,
        );

        return $results;
    }

    /**
     * @param list<UpdatePriceCommand> $batch
     *
     * @return array{items: list<array<string, string|float>>, sendToEbay: false}
     */
    private static function formatBatchData(array $batch): array
    {
        return [
            'items' => \array_map(self::formatItem(...), $batch),
            'sendToEbay' => false,
        ];
    }

    /**
     * @return array<string, string|float>
     */
    private static function formatItem(UpdatePriceCommand $command): array
    {
        $item = ['sku' => $command->sku->value];

        if ($command->price !== null) {
            $item['price'] = $command->price->toGross();
        }

        if ($command->salePrice !== null) {
            $item['salePrice'] = $command->salePrice->toGross();
        }

        return $item;
    }
}
