<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Linnworks;

use App\Application\Contracts\Linnworks\InventoryUpdateClientInterface;
use App\Application\Contracts\Shopwired\PriceUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\SaleReconciliationDispatcherInterface;
use App\Application\Shopwired\PricingUpdate\Results\PriceUpdateClientResult;
use App\Application\Shopwired\PricingUpdate\UseCases\UpdateProductSellingPricesUseCase;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\ValueObjects\PriceUpdateItemResult;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Inventory\Enums\ExtendedPropertyName;
use App\Domain\Inventory\ValueObjects\ExtendedPropertyWrite;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class NewPriceReachesLinnworksTest extends TestCase
{
    use DatabaseTransactions;

    private const int PRODUCT_ID = 2_147_460_001;

    private const string MASTER_SKU = 'BUGHUNT-MASTER';

    private const string INHERITING_SKU = 'BUGHUNT-INHERITS';

    private const string OWN_PRICE_SKU = 'BUGHUNT-OWN-PRICE';

    private float $shopwiredPrice = 20.0;

    private bool $priceWriteAnswerIsLost = false;

    private bool $nextProductReadFails = false;

    /** @var array<string, list<string>> SKU => every SellingPriceGross written to Linnworks, in order */
    private array $linnworksPrices = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->app->instance(SaleReconciliationDispatcherInterface::class, Mockery::mock(SaleReconciliationDispatcherInterface::class)->shouldIgnoreMissing());
        $this->bindShopwired();
        $this->bindLinnworks();

        $this->app->make(ProductRepositoryInterface::class)->save($this->productInShopwired());
    }

    #[Test]
    public function linnworks_gets_the_new_price_when_the_read_back_from_shopwired_fails(): void
    {
        $this->nextProductReadFails = true;

        $this->setMasterPrice(30.0);

        self::assertSame(['30.00'], $this->linnworksPrices[self::MASTER_SKU] ?? null);
    }

    #[Test]
    public function linnworks_gets_the_new_price_when_shopwired_took_it_but_the_answer_was_lost(): void
    {
        $this->priceWriteAnswerIsLost = true;
        $this->setMasterPrice(30.0);

        $this->priceWriteAnswerIsLost = false;
        $this->setMasterPrice(30.0);

        self::assertSame(30.0, $this->shopwiredPrice);
        self::assertSame(['30.00'], $this->linnworksPrices[self::MASTER_SKU] ?? null);
    }

    #[Test]
    public function linnworks_gets_the_new_price_of_a_variation_that_inherits_it(): void
    {
        $this->setMasterPrice(30.0);

        self::assertSame(['30.00'], $this->linnworksPrices[self::MASTER_SKU] ?? null);
        self::assertSame(['30.00'], $this->linnworksPrices[self::INHERITING_SKU] ?? null);
    }

    #[Test]
    public function a_variation_with_its_own_price_is_left_alone_when_the_parent_price_changes(): void
    {
        $this->setMasterPrice(30.0);

        self::assertSame(['30.00'], $this->linnworksPrices[self::MASTER_SKU] ?? null);
        self::assertArrayNotHasKey(self::OWN_PRICE_SKU, $this->linnworksPrices);
    }

    private function setMasterPrice(float $gross): void
    {
        $this->app->make(UpdateProductSellingPricesUseCase::class)->execute([
            new UpdatePriceCommand(Sku::fromTrusted(self::MASTER_SKU), price: Money::inclusive($gross)),
        ]);
    }

    private function bindShopwired(): void
    {
        $prices = Mockery::mock(PriceUpdateClientInterface::class);
        $prices->allows('updatePrices')->andReturnUsing(function (array $commands): PriceUpdateClientResult {
            $this->shopwiredPrice = $commands[0]->price->toGross();

            return $this->priceWriteAnswerIsLost
                ? new PriceUpdateClientResult(results: [], transportFailures: [new ExternalServiceUnavailableException('Shopwired')])
                : new PriceUpdateClientResult(results: [new PriceUpdateItemResult($commands[0]->sku, updated: true, productId: IntId::from(self::PRODUCT_ID))]);
        });
        $this->app->instance(PriceUpdateClientInterface::class, $prices);

        $products = Mockery::mock(ProductClientInterface::class);
        $products->allows('getProductById')->andReturnUsing(function (): Product {
            if ($this->nextProductReadFails) {
                $this->nextProductReadFails = false;

                throw new ExternalServiceUnavailableException('Shopwired');
            }

            return $this->productInShopwired();
        });
        $this->app->instance(ProductClientInterface::class, $products);
    }

    private function bindLinnworks(): void
    {
        $linnworks = Mockery::mock(InventoryUpdateClientInterface::class);
        $linnworks->allows('setExtendedProperties')->andReturnUsing(function (Sku $sku, array $properties): void {
            $gross = \array_find($properties, static fn(ExtendedPropertyWrite $p): bool => $p->name === ExtendedPropertyName::SellingPriceGross);
            $this->linnworksPrices[$sku->value][] = $gross->value;
        });
        $this->app->instance(InventoryUpdateClientInterface::class, $linnworks);
    }

    private function productInShopwired(): Product
    {
        return new Product(
            id: self::PRODUCT_ID,
            sku: self::MASTER_SKU,
            gtin: null,
            title: 'Bug hunt product',
            description: null,
            slug: 'bug-hunt-product',
            url: 'https://example.com/bug-hunt',
            price: $this->shopwiredPrice,
            costPrice: null,
            salePrice: null,
            comparePrice: null,
            stock: 1,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            weight: null,
            metaTitle: null,
            metaDescription: null,
            categoryIds: [],
            variations: [
                self::variation(2_147_460_002, self::INHERITING_SKU, null),
                self::variation(2_147_460_003, self::OWN_PRICE_SKU, 25.0),
            ],
            images: [],
            rawCustomFields: [],
            customFields: CustomFieldValueList::empty(),
            rawFilters: [],
            filters: [],
            sortOrder: null,
            createdAt: new DateTimeImmutable('2026-01-01'),
            updatedAt: new DateTimeImmutable('2026-01-01'),
        );
    }

    private static function variation(int $id, string $sku, ?float $priceOverride): ProductVariation
    {
        return new ProductVariation(
            id: $id,
            productExternalId: self::PRODUCT_ID,
            sku: $sku,
            priceOverride: $priceOverride,
            costPrice: null,
            salePrice: null,
            stock: 1,
            weight: null,
            gtin: null,
            mpn: null,
            imageIndex: null,
        );
    }
}
