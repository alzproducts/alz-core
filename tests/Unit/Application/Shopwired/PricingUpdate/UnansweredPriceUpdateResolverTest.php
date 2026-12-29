<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\PricingUpdate;

use App\Application\Shopwired\PricingUpdate\Results\BatchApiResult;
use App\Application\Shopwired\PricingUpdate\Results\FailedPriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\UnansweredPriceUpdateResolver;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductRetailPricing;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\ResolvedPriceUpdate;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Shared\Money\ValueObjects\Money;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(UnansweredPriceUpdateResolver::class)]
final class UnansweredPriceUpdateResolverTest extends TestCase
{
    private const float OLD_PRICE = 20.00;

    private const float NEW_PRICE = 30.00;

    #[Test]
    public function a_failed_read_back_leaves_the_result_as_it_was(): void
    {
        $apiResult = self::lostAnswer();

        self::assertSame($apiResult, UnansweredPriceUpdateResolver::resolve($apiResult, self::sent('A'), null));
    }

    #[Test]
    public function a_result_without_temporary_failures_is_left_as_it_was(): void
    {
        $apiResult = new BatchApiResult(updatedSkus: [], permanentFailures: [], temporaryFailures: []);

        self::assertSame(
            $apiResult,
            UnansweredPriceUpdateResolver::resolve($apiResult, self::sent('A'), self::liveProduct(['A' => self::NEW_PRICE])),
        );
    }

    #[Test]
    public function saved_prices_join_the_answered_ones_and_clear_the_temporary_failure(): void
    {
        $result = UnansweredPriceUpdateResolver::resolve(
            self::lostAnswer(updated: ['A']),
            self::sent('A', 'B', 'C'),
            self::liveProduct(['A' => self::NEW_PRICE, 'B' => self::NEW_PRICE, 'C' => self::NEW_PRICE]),
        );

        self::assertSame(['A', 'B', 'C'], self::updatedSkus($result));
        self::assertSame([], $result->temporaryFailures);
    }

    #[Test]
    public function one_unsaved_price_keeps_the_temporary_failure(): void
    {
        $apiResult = self::lostAnswer();

        $result = UnansweredPriceUpdateResolver::resolve(
            $apiResult,
            self::sent('A', 'B'),
            self::liveProduct(['A' => self::OLD_PRICE, 'B' => self::NEW_PRICE]),
        );

        self::assertSame(['B'], self::updatedSkus($result));
        self::assertSame($apiResult->temporaryFailures, $result->temporaryFailures);
    }

    #[Test]
    public function a_sku_missing_from_the_read_back_is_not_counted_as_saved(): void
    {
        $apiResult = self::lostAnswer();

        $result = UnansweredPriceUpdateResolver::resolve($apiResult, self::sent('A'), self::liveProduct([]));

        self::assertSame([], self::updatedSkus($result));
        self::assertSame($apiResult->temporaryFailures, $result->temporaryFailures);
    }

    #[Test]
    public function a_price_shopwired_refused_is_not_counted_as_saved(): void
    {
        $refusal = new FailedPriceUpdateResult(Sku::fromTrusted('A'), 'refused');

        $result = UnansweredPriceUpdateResolver::resolve(
            self::lostAnswer(permanentFailures: [$refusal]),
            self::sent('A', 'B'),
            self::liveProduct(['A' => self::NEW_PRICE, 'B' => self::NEW_PRICE]),
        );

        self::assertSame(['B'], self::updatedSkus($result));
        self::assertSame([$refusal], $result->permanentFailures);
        self::assertSame([], $result->temporaryFailures);
    }

    #[Test]
    public function a_refusal_that_names_no_sku_answers_for_none(): void
    {
        $result = UnansweredPriceUpdateResolver::resolve(
            self::lostAnswer(permanentFailures: [new FailedPriceUpdateResult(null, 'refused')]),
            self::sent('A'),
            self::liveProduct(['A' => self::NEW_PRICE]),
        );

        self::assertSame(['A'], self::updatedSkus($result));
    }

    /**
     * @param list<string> $updated
     * @param list<FailedPriceUpdateResult> $permanentFailures
     */
    private static function lostAnswer(array $updated = [], array $permanentFailures = []): BatchApiResult
    {
        return new BatchApiResult(
            updatedSkus: \array_map(Sku::fromTrusted(...), $updated),
            permanentFailures: $permanentFailures,
            temporaryFailures: [new FailedPriceUpdateResult(null, 'timed out')],
        );
    }

    /**
     * @return array<string, ResolvedPriceUpdate>
     */
    private static function sent(string ...$skus): array
    {
        $sent = [];
        foreach ($skus as $sku) {
            $sent[$sku] = ResolvedPriceUpdate::fromCommand(
                new UpdatePriceCommand(Sku::fromTrusted($sku), price: Money::inclusive(self::NEW_PRICE)),
                new ProductRetailPricing(Money::inclusive(self::OLD_PRICE)),
            );
        }

        return $sent;
    }

    /**
     * @return list<string>
     */
    private static function updatedSkus(BatchApiResult $result): array
    {
        return \array_map(static fn(Sku $sku): string => $sku->value, $result->updatedSkus);
    }

    /**
     * @param array<string, float> $livePrices variation SKU => the price ShopWired now holds
     */
    private static function liveProduct(array $livePrices): Product
    {
        $variations = [];
        foreach ($livePrices as $sku => $price) {
            $variations[] = new ProductVariation(
                id: \count($variations) + 1,
                productExternalId: 42,
                sku: $sku,
                priceOverride: $price,
                costPrice: null,
                salePrice: null,
                stock: 50,
                weight: null,
                gtin: null,
                mpn: null,
                imageIndex: null,
            );
        }

        return new Product(
            id: 42,
            sku: 'MASTER',
            gtin: null,
            title: 'Test Product',
            description: null,
            slug: 'test-product',
            url: 'https://example.com/test',
            price: self::OLD_PRICE,
            costPrice: null,
            salePrice: null,
            comparePrice: null,
            stock: 100,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            weight: null,
            metaTitle: null,
            metaDescription: null,
            categoryIds: [],
            variations: $variations,
            images: [],
            rawCustomFields: [],
            customFields: CustomFieldValueList::empty(),
            rawFilters: [],
            filters: [],
            sortOrder: null,
            createdAt: new DateTimeImmutable('2024-01-01'),
            updatedAt: new DateTimeImmutable('2024-01-01'),
        );
    }
}
