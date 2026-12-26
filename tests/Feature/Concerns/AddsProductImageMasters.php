<?php

declare(strict_types=1);

namespace Tests\Feature\Concerns;

use App\Application\Catalog\Commands\AddProductImageMasterCommand;
use App\Application\Catalog\Enums\ProductImageMasterFormat;
use App\Application\Catalog\Enums\ProductImageMasterSource;
use App\Application\Contracts\Catalog\ProductImageRepositoryInterface;
use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait AddsProductImageMasters
{
    protected function productImage(int $shopwiredImageId, string $url = 'https://cdn.example.test/master.jpg'): Uuid
    {
        $this->app->make(ProductImageRepositoryInterface::class)->recordAssociated(IntId::from(2147462001), [
            new ProductImage(id: $shopwiredImageId, url: $url, description: null, sortOrder: 0),
        ]);

        return new Uuid(DB::table('catalog.product_images')->where('shopwired_image_id', $shopwiredImageId)->value('id'));
    }

    protected function addMaster(Uuid $imageId, int $version, int $width, int $height, ?string $storageKey = null, ProductImageMasterSource $source = ProductImageMasterSource::Uploaded): void
    {
        $this->app->make(ProductImageRepositoryInterface::class)->addMaster(new AddProductImageMasterCommand(
            id: new Uuid(Str::uuid7()->toString()),
            imageId: $imageId,
            version: $version,
            storageKey: $storageKey ?? "masters/{$imageId->value}/{$version}.jpg",
            width: $width,
            height: $height,
            fileSize: 123_456,
            format: ProductImageMasterFormat::Jpeg,
            source: $source,
        ));
    }
}
