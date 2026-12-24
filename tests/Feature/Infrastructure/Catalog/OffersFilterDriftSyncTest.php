<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog;

use App\Application\Catalog\UseCases\SyncOffersFiltersUseCase;
use App\Domain\Catalog\Product\ValueObjects\FilterValueChange;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Catalog\Dispatchers\QueuedCatalogSyncDispatcher;
use App\Infrastructure\Catalog\Repositories\OffersFilterQueryRepository;
use App\Infrastructure\Jobs\Catalog\UpdateProductFilterJob;
use App\Infrastructure\Shopwired\Clients\ProductClient;
use App\Infrastructure\Shopwired\Clients\ProductUpdateClient;
use App\Infrastructure\Shopwired\Enums\FilterGroupOptionNo;
use App\Infrastructure\Shopwired\Enums\ShopwiredTraffic;
use App\Infrastructure\Shopwired\Factories\ProductDomainFactory;
use App\Infrastructure\Shopwired\ShopwiredConfig;
use App\Infrastructure\Shopwired\ShopwiredErrorHandler;
use App\Infrastructure\Shopwired\ShopwiredHttpTransport;
use App\Infrastructure\Support\TransientLogThrottle;
use Closure;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Shopwired\ScriptedLimiterRedis;
use Tests\TestCase;

#[CoversClass(OffersFilterQueryRepository::class)]
#[CoversClass(QueuedCatalogSyncDispatcher::class)]
#[CoversClass(ProductUpdateClient::class)]
#[CoversClass(UpdateProductFilterJob::class)]
final class OffersFilterDriftSyncTest extends TestCase
{
    use DatabaseTransactions;

    private const int SIBLING_PRODUCT = 2147480111;

    private const int PLAIN_PRODUCT = 2147480112;

    private const int ENDED_SALE_PRODUCT = 2147480113;

    /** @var array<int, array<int|string, list<string>>> each product's live ShopWired filters, by product id */
    private array $liveFilters = [];

    /** @var (Closure(): void)|null runs once, between the first job's read and its write */
    private ?Closure $betweenReadAndWrite = null;

    #[Test]
    public function a_drifted_product_is_sent_only_its_on_sale_change(): void
    {
        self::insertProduct(self::SIBLING_PRODUCT, onSale: true, offersSlot: ['Free Delivery']);
        self::insertProduct(self::PLAIN_PRODUCT, onSale: true, offersSlot: []);
        self::insertProduct(self::ENDED_SALE_PRODUCT, onSale: false, offersSlot: ['Free Delivery', 'On Sale']);

        $dispatched = self::runSync();

        self::assertSame(FilterGroupOptionNo::Offers->value, $dispatched[self::SIBLING_PRODUCT]->optionNo);
        self::assertChange(isPresent: true, job: $dispatched[self::SIBLING_PRODUCT]);
        self::assertChange(isPresent: true, job: $dispatched[self::PLAIN_PRODUCT]);
        self::assertChange(isPresent: false, job: $dispatched[self::ENDED_SALE_PRODUCT]);
    }

    #[Test]
    public function an_update_still_waiting_in_the_queue_is_not_queued_again(): void
    {
        self::insertProduct(self::SIBLING_PRODUCT, onSale: true, offersSlot: []);
        Queue::fake();

        \app(SyncOffersFiltersUseCase::class)->execute();
        \app(SyncOffersFiltersUseCase::class)->execute();

        self::assertCount(1, self::queuedFor(self::SIBLING_PRODUCT));
    }

    #[Test]
    public function a_changed_value_is_queued_behind_a_waiting_update(): void
    {
        self::insertProduct(self::SIBLING_PRODUCT, onSale: true, offersSlot: []);
        Queue::fake();
        \app(SyncOffersFiltersUseCase::class)->execute();
        DB::table('shopwired.products')
            ->where('external_id', self::SIBLING_PRODUCT)
            ->update(['sale_price' => null, 'filters' => \json_encode(['14' => ['On Sale']])]);

        \app(SyncOffersFiltersUseCase::class)->execute();

        $queued = self::queuedFor(self::SIBLING_PRODUCT);
        self::assertCount(2, $queued);
        self::assertChange(isPresent: false, job: $queued[1]);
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

        self::assertSame(['2' => ['Yes'], '14' => ['Free Delivery', 'On Sale']], $filters);
    }

    #[Test]
    public function queued_offers_update_keeps_newer_sibling_values(): void
    {
        self::insertProduct(self::SIBLING_PRODUCT, onSale: true, offersSlot: ['Free Delivery']);
        $job = self::runSync()[self::SIBLING_PRODUCT];
        $this->fakeShopwired([self::SIBLING_PRODUCT => ['2' => ['Yes'], '14' => ['Clearance', 'On sale', 'Free Gift']]]);

        $this->runAsWorker($job);

        self::assertSame(['2' => ['Yes'], '14' => ['Clearance', 'Free Gift', 'On Sale']], $this->liveFilters[self::SIBLING_PRODUCT]);
    }

    #[Test]
    public function removing_on_sale_keeps_live_siblings(): void
    {
        self::insertProduct(self::ENDED_SALE_PRODUCT, onSale: false, offersSlot: ['On Sale']);
        $job = self::runSync()[self::ENDED_SALE_PRODUCT];
        $this->fakeShopwired([self::ENDED_SALE_PRODUCT => ['14' => ['Free Gift', 'On sale']]]);

        $this->runAsWorker($job);

        self::assertSame(['14' => ['Free Gift']], $this->liveFilters[self::ENDED_SALE_PRODUCT]);
    }

    #[Test]
    public function removing_the_last_offers_value_removes_the_slot(): void
    {
        self::insertProduct(self::ENDED_SALE_PRODUCT, onSale: false, offersSlot: ['Free Delivery', 'On Sale']);
        $job = self::runSync()[self::ENDED_SALE_PRODUCT];
        $this->fakeShopwired([self::ENDED_SALE_PRODUCT => ['2' => ['Yes'], '14' => ['On Sale']]]);

        $this->runAsWorker($job);

        self::assertSame(['2' => ['Yes']], $this->liveFilters[self::ENDED_SALE_PRODUCT]);
    }

    #[Test]
    public function overlapping_filter_updates_keep_both_slots(): void
    {
        self::insertProduct(self::PLAIN_PRODUCT, onSale: true, offersSlot: []);
        $offers = self::runSync()[self::PLAIN_PRODUCT];
        $rating = self::ratingJob(self::PLAIN_PRODUCT);
        $this->fakeShopwired([self::PLAIN_PRODUCT => ['2' => ['Yes']]]);
        $this->betweenReadAndWrite = fn() => $this->runAsWorker($offers);

        $this->runAsWorker($rating);

        if ($offers->job->isReleased()) {
            $this->runAsWorker($offers);
        }

        self::assertSame(['2' => ['Yes'], '15' => ['4'], '14' => ['On Sale']], $this->liveFilters[self::PLAIN_PRODUCT]);
    }

    #[Test]
    public function filter_updates_for_different_products_run_in_parallel(): void
    {
        $first = self::ratingJob(self::SIBLING_PRODUCT);
        $second = self::ratingJob(self::PLAIN_PRODUCT);
        $this->fakeShopwired([self::SIBLING_PRODUCT => ['2' => ['Yes']], self::PLAIN_PRODUCT => ['2' => ['Yes']]]);
        $this->betweenReadAndWrite = fn() => $this->runAsWorker($second);

        $this->runAsWorker($first);

        $first->assertNotReleased();
        $second->assertNotReleased();
        self::assertSame(['2' => ['Yes'], '15' => ['4']], $this->liveFilters[self::SIBLING_PRODUCT]);
        self::assertSame(['2' => ['Yes'], '15' => ['4']], $this->liveFilters[self::PLAIN_PRODUCT]);
    }

    private static function assertChange(bool $isPresent, UpdateProductFilterJob $job): void
    {
        self::assertInstanceOf(FilterValueChange::class, $job->filterValues);
        self::assertSame('On Sale', $job->filterValues->value);
        self::assertSame($isPresent, $job->filterValues->isPresent);
    }

    private static function ratingJob(int $productId): UpdateProductFilterJob
    {
        return new UpdateProductFilterJob(IntId::from($productId), FilterGroupOptionNo::CustomerRating->value, ['4']);
    }

    /** @param array<int, array<int|string, list<string>>> $liveFilters */
    private function fakeShopwired(array $liveFilters): void
    {
        $this->liveFilters = $liveFilters;
        Http::fake(function (Request $request) {
            $productId = (int) \basename((string) \parse_url($request->url(), PHP_URL_PATH));
            $asRead = $this->liveFilters[$productId];

            if ($request->method() === 'PUT') {
                $this->liveFilters[$productId] = $request->data()['filters'];
            } elseif ($this->betweenReadAndWrite !== null) {
                $overlapping = $this->betweenReadAndWrite;
                $this->betweenReadAndWrite = null;
                $overlapping();
            }

            return Http::response(self::productPayload($productId, $asRead));
        });
    }

    private function runAsWorker(UpdateProductFilterJob $job): void
    {
        $job->withFakeQueueInteractions();

        new Pipeline($this->app)
            ->send($job)
            ->through($job->middleware())
            ->then(static fn(UpdateProductFilterJob $job) => $job->handle(self::updateClient()));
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

    /** @return list<UpdateProductFilterJob> */
    private static function queuedFor(int $productId): array
    {
        return Queue::pushed(
            UpdateProductFilterJob::class,
            static fn(UpdateProductFilterJob $job): bool => $job->productId->value === $productId,
        )->values()->all();
    }

    private static function updateClient(): ProductUpdateClient
    {
        $transport = new ShopwiredHttpTransport(
            new ShopwiredConfig(apiKey: 'test-api-key', apiSecret: 'test-api-secret', timeout: 30),
            new ShopwiredErrorHandler(\app(TransientLogThrottle::class)),
            ScriptedLimiterRedis::limiter(),
            ShopwiredTraffic::Background,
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
