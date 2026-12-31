<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Contracts\Catalog\ImageQualityReportQueryRepositoryInterface;
use App\Application\Contracts\Catalog\OrphanedProductImageRepositoryInterface;
use App\Application\Contracts\Catalog\ProductImageFileInspectorInterface;
use App\Application\Contracts\Catalog\ProductImageHealthRepositoryInterface;
use App\Application\Contracts\Catalog\ProductImageImportRepositoryInterface;
use App\Application\Contracts\Catalog\ProductImageMasterStorageInterface;
use App\Application\Contracts\Catalog\ProductImageQueryRepositoryInterface;
use App\Application\Contracts\Catalog\ProductImageRemovalRepositoryInterface;
use App\Application\Contracts\Catalog\ProductImageRepositoryInterface;
use App\Application\Contracts\Catalog\ProductImageShopCopyMakerInterface;
use App\Application\Contracts\Catalog\ProductImageShopCopyStorageInterface;
use App\Application\Contracts\Catalog\ProductImageUploadRepositoryInterface;
use App\Application\Contracts\Catalog\StaleProductImageQueryRepositoryInterface;
use App\Infrastructure\Catalog\Product\Repositories\EloquentProductImageImportRepository;
use App\Infrastructure\Catalog\Product\Repositories\EloquentProductImageRemovalRepository;
use App\Infrastructure\Catalog\Product\Repositories\EloquentProductImageRepository;
use App\Infrastructure\Catalog\Product\Repositories\EloquentProductImageUploadRepository;
use App\Infrastructure\Catalog\Repositories\ImageQualityReportQueryRepository;
use App\Infrastructure\Catalog\Repositories\OrphanedProductImageRepository;
use App\Infrastructure\Catalog\Repositories\ProductImageHealthRepository;
use App\Infrastructure\Catalog\Repositories\ProductImageQueryRepository;
use App\Infrastructure\Catalog\Repositories\StaleProductImageQueryRepository;
use App\Infrastructure\Imaging\VipsProductImageFileInspector;
use App\Infrastructure\Imaging\VipsProductImageShopCopyMaker;
use App\Infrastructure\Storage\R2ProductImageMasterStorage;
use App\Infrastructure\Storage\R2ProductImageShopCopyStorage;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\ServiceProvider;
use Override;

final class ProductImageServiceProvider extends ServiceProvider implements DeferrableProvider
{
    #[Override]
    public function register(): void
    {
        $this->app->scoped(ProductImageRepositoryInterface::class, EloquentProductImageRepository::class);
        $this->app->scoped(ProductImageImportRepositoryInterface::class, EloquentProductImageImportRepository::class);
        $this->app->scoped(ProductImageUploadRepositoryInterface::class, EloquentProductImageUploadRepository::class);
        $this->app->scoped(ProductImageRemovalRepositoryInterface::class, EloquentProductImageRemovalRepository::class);
        $this->app->scoped(ProductImageQueryRepositoryInterface::class, ProductImageQueryRepository::class);
        $this->app->scoped(StaleProductImageQueryRepositoryInterface::class, StaleProductImageQueryRepository::class);
        $this->app->scoped(ImageQualityReportQueryRepositoryInterface::class, ImageQualityReportQueryRepository::class);
        $this->app->scoped(ProductImageHealthRepositoryInterface::class, ProductImageHealthRepository::class);
        $this->app->scoped(OrphanedProductImageRepositoryInterface::class, OrphanedProductImageRepository::class);
        $this->app->scoped(ProductImageFileInspectorInterface::class, VipsProductImageFileInspector::class);
        $this->app->scoped(ProductImageMasterStorageInterface::class, R2ProductImageMasterStorage::class);
        $this->app->scoped(ProductImageShopCopyMakerInterface::class, VipsProductImageShopCopyMaker::class);
        $this->app->scoped(ProductImageShopCopyStorageInterface::class, R2ProductImageShopCopyStorage::class);
    }

    /** @return list<class-string> */
    #[Override]
    public function provides(): array
    {
        return [
            ProductImageRepositoryInterface::class,
            ProductImageImportRepositoryInterface::class,
            ProductImageUploadRepositoryInterface::class,
            ProductImageRemovalRepositoryInterface::class,
            ProductImageQueryRepositoryInterface::class,
            StaleProductImageQueryRepositoryInterface::class,
            ImageQualityReportQueryRepositoryInterface::class,
            ProductImageHealthRepositoryInterface::class,
            OrphanedProductImageRepositoryInterface::class,
            ProductImageFileInspectorInterface::class,
            ProductImageMasterStorageInterface::class,
            ProductImageShopCopyMakerInterface::class,
            ProductImageShopCopyStorageInterface::class,
        ];
    }
}
