<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Controllers\ProductImages;

use App\Application\Contracts\Catalog\ProductImageRepositoryInterface;
use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\ValueObjects\IntId;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Override;
use Tests\Feature\Concerns\SeedsShopwiredProductSkus;
use Tests\Feature\Concerns\SendsRoleTokens;
use Tests\Support\Shopwired\FakeShopwiredProduct;
use Tests\Support\Storage\InMemoryS3Bucket;
use Tests\TestCase;

/**
 * Two products, the first behind a fake ShopWired. Queued jobs run at once unless a test fakes the queue.
 */
abstract class ProductImageEndpointTestCase extends TestCase
{
    use DatabaseTransactions;
    use SeedsShopwiredProductSkus;
    use SendsRoleTokens;

    protected const int PRODUCT_ID = 2147466001;

    protected const int OTHER_PRODUCT_ID = 2147466002;

    protected const string UNKNOWN_IMAGE = '0193f000-0000-7000-8000-000000000001';

    /** The ID ShopWired gives the first image a test adds. */
    protected const int NEW = 9700;

    protected InMemoryS3Bucket $bucket;

    protected FakeShopwiredProduct $shop;

    private int $nextShopwiredExternalId = self::PRODUCT_ID;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        $this->fakeSupabaseJwks();
        $this->bucket = InMemoryS3Bucket::behindDisk('r2');
        $this->shop = FakeShopwiredProduct::install($this->bucket, self::PRODUCT_ID, self::NEW);
        $this->product('IMAGE-P1', 'Product with images');
        $this->product('IMAGE-P2', 'Other product');
    }

    protected static function url(?string $imageId = null, int $productId = self::PRODUCT_ID): string
    {
        return "/api/products/{$productId}/images" . ($imageId === null ? '' : "/{$imageId}");
    }

    /**
     * Puts images in ShopWired and in the synced product.
     */
    protected function givenShopImages(int ...$shopwiredImageIds): void
    {
        $images = [];
        foreach (\array_values($shopwiredImageIds) as $position => $id) {
            $this->shop->images[$id] = ['description' => "Alt text {$id}", 'sortOrder' => $position];
            $images[] = new ProductImage($id, FakeShopwiredProduct::url($id), "Alt text {$id}", $position);
        }

        DB::table('shopwired.products')->where('external_id', self::PRODUCT_ID)->update(['images' => \json_encode(\array_map(
            static fn(ProductImage $image): array => ['id' => $image->id, 'url' => $image->url, 'description' => $image->description, 'sort_order' => $image->sortOrder],
            $images,
        ), \JSON_THROW_ON_ERROR)]);
        $this->app->make(ProductImageRepositoryInterface::class)->recordAssociated(IntId::from(self::PRODUCT_ID), $images);
    }

    protected function imageId(int $shopwiredImageId): string
    {
        return DB::table('catalog.product_images')->where('shopwired_image_id', $shopwiredImageId)->value('id');
    }

    /** @return TestResponse<JsonResponse> */
    protected function upload(UploadedFile $file, ?string $altText = null, int $productId = self::PRODUCT_ID): TestResponse
    {
        return $this->asRole('admin')->post(self::url(productId: $productId), self::form($file, $altText), ['Accept' => 'application/json']);
    }

    /** @return TestResponse<JsonResponse> */
    protected function replace(string $imageId, UploadedFile $file, ?string $altText = null, int $productId = self::PRODUCT_ID): TestResponse
    {
        return $this->asRole('admin')->put(self::url($imageId, $productId), self::form($file, $altText), ['Accept' => 'application/json']);
    }

    /** @return TestResponse<JsonResponse> */
    protected function remove(string $imageId, int $productId = self::PRODUCT_ID): TestResponse
    {
        return $this->asRole('admin')->deleteJson(self::url($imageId, $productId));
    }

    /** @return TestResponse<JsonResponse> */
    protected function images(int $productId = self::PRODUCT_ID): TestResponse
    {
        return $this->asRole('admin')->getJson(self::url(productId: $productId));
    }

    /** @return list<array{int, string}> Version and file of each master, oldest first */
    protected function masters(string $imageId): array
    {
        return DB::table('catalog.product_image_masters')
            ->where('product_image_id', $imageId)
            ->orderBy('version')
            ->get(['version', 'storage_key'])
            ->map(fn(object $master): array => [$master->version, $this->bucket->objects[$master->storage_key]])
            ->all();
    }

    protected static function jpeg(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('photo.jpg', self::fixture('photo-640x480.jpg'));
    }

    protected static function otherJpeg(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('rotated.jpg', self::fixture('rotated-p3-320x240.jpg'));
    }

    protected static function fixture(string $name): string
    {
        return (string) \file_get_contents(\base_path("tests/Fixtures/Images/{$name}"));
    }

    /** @return array{image: UploadedFile, alt_text?: string} */
    private static function form(UploadedFile $file, ?string $altText): array
    {
        return ['image' => $file, ...($altText === null ? [] : ['alt_text' => $altText])];
    }
}
