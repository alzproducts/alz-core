<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog;

use App\Application\Catalog\UseCases\SyncOffersFiltersUseCase;
use App\Infrastructure\Catalog\Dispatchers\QueuedCatalogSyncDispatcher;
use App\Infrastructure\Catalog\Repositories\OffersFilterQueryRepository;
use App\Infrastructure\Jobs\Catalog\UpdateProductFilterJob;
use App\Infrastructure\Shopwired\Clients\ProductClient;
use App\Infrastructure\Shopwired\Clients\ProductUpdateClient;
use App\Infrastructure\Shopwired\Enums\FilterGroupOptionNo;
use App\Infrastructure\Shopwired\Factories\ProductDomainFactory;
use App\Infrastructure\Shopwired\ShopwiredConfig;
use App\Infrastructure\Shopwired\ShopwiredErrorHandler;
use App\Infrastructure\Shopwired\ShopwiredHttpTransport;
use App\Infrastructure\Support\TransientLogThrottle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(OffersFilterQueryRepository::class)]
#[CoversClass(QueuedCatalogSyncDispatcher::class)]
#[CoversClass(ProductUpdateClient::class)]
final class OffersFilterDriftSyncTest extends TestCase
{
    use DatabaseTransactions;

    private const int SIBLING_PRODUCT = 2147480111;

    private const int PLAIN_PRODUCT = 2147480112;

    private const int ENDED_SALE_PRODUCT = 2147480113;

    #[Test]
    public function a_product_with_a_sibling_value_is_dispatched_with_both_values(): void
    {
        self::insertProduct(self::SIBLING_PRODUCT, onSale: true, offersSlot: ['Free Delivery']);

        $dispatched = self::runSync();

        self::assertSame(['Free Delivery', 'On Sale'], $dispatched[self::SIBLING_PRODUCT]->filterValues);
        self::assertSame(FilterGroupOptionNo::Offers->value, $dispatched[self::SIBLING_PRODUCT]->optionNo);
    }

    #[Test]
    public function a_sibling_value_on_one_product_does_not_stop_the_others(): void
    {
        self::insertProduct(self::SIBLING_PRODUCT, onSale: true, offersSlot: ['Free Delivery']);
        self::insertProduct(self::PLAIN_PRODUCT, onSale: true, offersSlot: []);

        $dispatched = self::runSync();

        self::assertSame(['Free Delivery', 'On Sale'], $dispatched[self::SIBLING_PRODUCT]->filterValues);
        self::assertSame(['On Sale'], $dispatched[self::PLAIN_PRODUCT]->filterValues);
    }

    #[Test]
    public function a_product_whose_sale_ended_keeps_only_its_sibling_value(): void
    {
        self::insertProduct(self::ENDED_SALE_PRODUCT, onSale: false, offersSlot: ['Free Delivery', 'On Sale']);
        self::insertProduct(self::PLAIN_PRODUCT, onSale: false, offersSlot: ['On Sale']);

        $dispatched = self::runSync();

        self::assertSame(['Free Delivery'], $dispatched[self::ENDED_SALE_PRODUCT]->filterValues);
        self::assertNull($dispatched[self::PLAIN_PRODUCT]->filterValues);
    }

    #[Test]
    public function the_shopwired_slot_ends_with_the_sibling_value_and_on_sale(): void
    {
        self::insertProduct(self::SIBLING_PRODUCT, onSale: true, offersSlot: ['Free Delivery']);
        $filters = ['2' => ['Yes'], '14' => ['Free Delivery']];
        Http::fake(static function (Request $request) use (&$filters) {
            if ($request->method() === 'PUT') {
                $filters = $request->data()['filters'];
            }

            return Http::response(self::productPayload(self::SIBLING_PRODUCT, $filters));
        });

        self::runSync()[self::SIBLING_PRODUCT]->handle(self::updateClient());

        self::assertEquals(['2' => ['Yes'], '14' => ['Free Delivery', 'On Sale']], $filters);
    }

    /** @return array<int, UpdateProductFilterJob> */
    private static function runSync(): array
    {
        Queue::fake();

        \app(SyncOffersFiltersUseCase::class)->execute();

        $jobs = [];

        foreach (Queue::pushed(UpdateProductFilterJob::class) as $job) {
            $jobs[$job->productId->value] = $job;
        }

        return $jobs;
    }

    private static function updateClient(): ProductUpdateClient
    {
        $transport = new ShopwiredHttpTransport(
            new ShopwiredConfig(apiKey: 'test-api-key', apiSecret: 'test-api-secret', timeout: 30),
            new ShopwiredErrorHandler(\app(TransientLogThrottle::class)),
        );

        return new ProductUpdateClient($transport, new ProductClient($transport, new ProductDomainFactory()));
    }

    /** @param list<string> $offersSlot */
    private static function insertProduct(int $externalId, bool $onSale, array $offersSlot): void
    {
        $now = \now();
        DB::table('shopwired.products')->insert([
            'external_id' => $externalId,
            'sku' => "OFFERS-{$externalId}",
            'title' => 'Offers drift product',
            'slug' => "offers-drift-{$externalId}",
            'url' => "/offers-drift-{$externalId}",
            'price' => '10.00',
            'sale_price' => $onSale ? '8.00' : null,
            'stock' => 5,
            'is_active' => true,
            'vat_exclusive' => false,
            'category_ids' => \json_encode([]),
            'filters' => \json_encode((object) ['14' => $offersSlot]),
            'shopwired_created_at' => $now,
            'shopwired_updated_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * @param array<int|string, list<string>> $filters
     * @return array<string, mixed>
     */
    private static function productPayload(int $externalId, array $filters): array
    {
        return [
            'id' => $externalId,
            'sku' => "OFFERS-{$externalId}",
            'gtin' => null,
            'title' => 'Offers drift product',
            'description' => null,
            'slug' => "offers-drift-{$externalId}",
            'url' => "/offers-drift-{$externalId}",
            'price' => 10.0,
            'costPrice' => null,
            'salePrice' => 8.0,
            'comparePrice' => null,
            'stock' => 5,
            'sortOrder' => null,
            'active' => true,
            'vatExclusive' => false,
            'vatRelief' => false,
            'weight' => null,
            'metaTitle' => null,
            'metaDescription' => null,
            'createdAt' => 'Thu, 01 Oct 2026 09:00:00 +0000',
            'updatedAt' => 'Thu, 01 Oct 2026 09:00:00 +0000',
            'variations' => [],
            'images' => [],
            'categories' => [],
            'filters' => $filters,
            'customFields' => [],
        ];
    }
}
