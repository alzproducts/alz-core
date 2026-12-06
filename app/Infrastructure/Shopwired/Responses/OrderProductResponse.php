<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Responses;

use App\Domain\Catalog\Order\ValueObjects\OrderProduct;
use App\Domain\Catalog\Order\ValueObjects\ProductVariation;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * @see https://shopwired.readme.io/reference/listorders
 */
#[MapInputName(SnakeCaseMapper::class)]
final class OrderProductResponse extends Data
{
    private const PREORDER_DATE_FORMAT = 'd/m/Y';

    /**
     * @param list<array{name: string, value: string}> $variation
     * @param list<array{name: string, value: string}> $customFields
     */
    public function __construct(
        public readonly int $id,
        public readonly string $title,
        public readonly string $sku,
        public readonly float $price,
        public readonly float $priceVat,
        public readonly float $total,
        public readonly float $totalVat,
        public readonly float $originalPrice,
        public readonly int $quantity,
        public readonly float $vatRate,
        public readonly ?string $comments = null,
        public readonly ?float $costPrice = null,
        public readonly array $variation = [],
        public readonly array $customFields = [],
    ) {}

    /**
     * @throws InvalidApiResponseException
     */
    public function toDomain(int $orderExternalId): OrderProduct
    {
        [$isPreorder, $preorderDate] = $this->parsePreorderInfo();

        return new OrderProduct(
            productId: $this->id,
            orderExternalId: $orderExternalId,
            title: $this->title,
            sku: $this->sku,
            price: $this->price,
            priceVat: $this->priceVat,
            total: $this->total,
            totalVat: $this->totalVat,
            originalPrice: $this->originalPrice,
            costPrice: $this->costPrice,
            quantity: $this->quantity,
            vatRate: $this->vatRate,
            comments: $this->comments ?? '',
            isPreorder: $isPreorder,
            preorderDate: $preorderDate,
            variation: \array_map(ProductVariation::fromArray(...), $this->variation),
            customFields: $this->customFields,
        );
    }

    /**
     * @return array{0: bool, 1: CarbonImmutable|null}
     *
     * @throws InvalidApiResponseException
     */
    private function parsePreorderInfo(): array
    {
        if ($this->comments === null || $this->comments === '') {
            return [false, null];
        }

        $lower = \mb_strtolower($this->comments);
        $pos = \mb_strpos($lower, 'preorder:');

        if ($pos === false) {
            if (\str_contains($lower, 'preorder')) {
                return [true, null];
            }

            return [false, null];
        }

        $dateStr = \mb_trim(\mb_substr($this->comments, $pos + 9));

        if ($dateStr !== '') {
            $date = CarbonImmutable::createFromFormat(self::PREORDER_DATE_FORMAT, $dateStr);

            if ($date === null) {
                throw new InvalidApiResponseException(
                    'ShopWired',
                    "Invalid preorder date format '{$dateStr}' in product comments. Expected DD/MM/YYYY.",
                );
            }

            return [true, $date->setTime(0, 0)];
        }

        return [true, null];
    }
}
