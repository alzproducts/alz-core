<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Catalog\Product\Repositories\EloquentProductImageRepository;
use App\Infrastructure\Catalog\Product\Repositories\RetiredProductImageRegister;
use App\Infrastructure\Shopwired\Repositories\EloquentProductRepository;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(EloquentProductRepository::class)]
#[CoversClass(EloquentProductImageRepository::class)]
#[CoversClass(RetiredProductImageRegister::class)]
final class ProductImageRecordSyncTest extends TestCase
{
    use DatabaseTransactions;

    private const int PRODUCT_ID = 2147461001;

    private const int KEPT_IMAGE = 9101;

    private const int REMOVED_IMAGE = 9102;

    private const int NEW_IMAGE = 9103;

    private const string FIRST_SYNC = '2026-12-01 09:00:00';

    private const string SECOND_SYNC = '2026-12-02 09:00:00';

    private ProductRepositoryInterface $repository;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = $this->app->make(ProductRepositoryInterface::class);
    }

    #[Test]
    public function a_sync_adds_new_images_refreshes_linked_ones_and_leaves_removed_ones_unchanged(): void
    {
        $this->syncAt(self::FIRST_SYNC, [self::image(self::KEPT_IMAGE, 1), self::image(self::REMOVED_IMAGE, 0)]);
        $firstIds = $this->recordIds();

        $this->syncAt(self::SECOND_SYNC, [self::image(self::KEPT_IMAGE, 0), self::image(self::NEW_IMAGE, 1)]);

        self::assertSame([
            self::KEPT_IMAGE => ['https://cdn.example.test/9101.jpg', 0, self::SECOND_SYNC],
            self::REMOVED_IMAGE => ['https://cdn.example.test/9102.jpg', 0, self::FIRST_SYNC],
            self::NEW_IMAGE => ['https://cdn.example.test/9103.jpg', 1, self::SECOND_SYNC],
        ], $this->records());
        self::assertSame($firstIds, \array_intersect_key($this->recordIds(), $firstIds));
    }

    #[Test]
    public function a_second_sync_of_the_same_product_creates_no_further_records(): void
    {
        $images = [self::image(self::KEPT_IMAGE, 0), self::image(self::NEW_IMAGE, 1)];

        $this->syncAt(self::FIRST_SYNC, $images);
        $firstIds = $this->recordIds();
        $this->syncAt(self::SECOND_SYNC, $images);

        self::assertCount(2, $firstIds);
        self::assertSame($firstIds, $this->recordIds());
    }

    #[Test]
    public function an_image_listed_twice_still_saves_the_product_with_one_record(): void
    {
        $this->syncAt(self::FIRST_SYNC, [self::image(self::KEPT_IMAGE, 0), self::image(self::KEPT_IMAGE, 1)]);

        self::assertSame([
            self::KEPT_IMAGE => ['https://cdn.example.test/9101.jpg', 1, self::FIRST_SYNC],
        ], $this->records());
    }

    #[Test]
    public function a_webhook_records_images_only_when_it_carried_them(): void
    {
        $this->travelTo(self::FIRST_SYNC);

        $this->repository->saveFromWebhook(self::product([self::image(self::NEW_IMAGE, 0)]), []);
        self::assertSame([], $this->records());

        $this->repository->saveFromWebhook(self::product([self::image(self::NEW_IMAGE, 0)]), ['images']);
        self::assertSame([
            self::NEW_IMAGE => ['https://cdn.example.test/9103.jpg', 0, self::FIRST_SYNC],
        ], $this->records());
    }

    #[Test]
    public function a_sync_that_still_lists_a_retired_image_creates_no_record_for_it(): void
    {
        $this->app->make(RetiredProductImageRegister::class)->add(IntId::from(self::PRODUCT_ID), self::REMOVED_IMAGE);

        $this->syncAt(self::FIRST_SYNC, [self::image(self::REMOVED_IMAGE, 0), self::image(self::KEPT_IMAGE, 1)]);

        self::assertSame([self::KEPT_IMAGE], \array_keys($this->records()));
    }

    /** @param list<ProductImage> $images */
    private function syncAt(string $time, array $images): void
    {
        $this->travelTo($time);
        $this->repository->save(self::product($images));
    }

    /** @return array<int, array{string, int, string}> */
    private function records(): array
    {
        return DB::table('catalog.product_images')
            ->where('product_external_id', self::PRODUCT_ID)
            ->orderBy('shopwired_image_id')
            ->selectRaw("shopwired_image_id, shopwired_url, position, to_char(last_associated_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI:SS') AS associated_at")
            ->get()
            ->mapWithKeys(static fn(object $row): array => [
                $row->shopwired_image_id => [$row->shopwired_url, $row->position, $row->associated_at],
            ])
            ->all();
    }

    /** @return array<int, string> */
    private function recordIds(): array
    {
        return DB::table('catalog.product_images')
            ->where('product_external_id', self::PRODUCT_ID)
            ->orderBy('shopwired_image_id')
            ->pluck('id', 'shopwired_image_id')
            ->all();
    }

    private static function image(int $id, int $sortOrder): ProductImage
    {
        return new ProductImage(id: $id, url: "https://cdn.example.test/{$id}.jpg", description: null, sortOrder: $sortOrder);
    }

    /** @param list<ProductImage> $images */
    private static function product(array $images): Product
    {
        $now = new DateTimeImmutable();

        return new Product(
            id: self::PRODUCT_ID,
            sku: 'IMAGE-RECORD-P1',
            gtin: null,
            title: 'Image record product',
            description: null,
            slug: 'image-record-p1',
            url: '/image-record-p1',
            price: 10.0,
            costPrice: null,
            salePrice: null,
            comparePrice: null,
            stock: 0,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            weight: null,
            metaTitle: null,
            metaDescription: null,
            categoryIds: [],
            variations: null,
            images: $images,
            rawCustomFields: [],
            customFields: CustomFieldValueList::empty(),
            rawFilters: [],
            filters: [],
            sortOrder: null,
            createdAt: $now,
            updatedAt: $now,
        );
    }
}
