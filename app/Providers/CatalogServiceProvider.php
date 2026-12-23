<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Catalog\AdsExclude\AdsExcludeRuleParams;
use App\Application\Catalog\UseCases\SyncBestSellersCategoryUseCase;
use App\Application\Contracts\Catalog\AdsExcludeLabelQueryRepositoryInterface;
use App\Application\Contracts\Catalog\AvailabilityFilterQueryRepositoryInterface;
use App\Application\Contracts\Catalog\BestSellersRankingStateQueryRepositoryInterface;
use App\Application\Contracts\Catalog\CatalogSyncDispatcherInterface;
use App\Application\Contracts\Catalog\CreditProductPopularityRankingSnapshotRepositoryInterface;
use App\Application\Contracts\Catalog\CustomFieldGeneralSettingsRepositoryInterface;
use App\Application\Contracts\Catalog\CustomFieldProductSettingsRepositoryInterface;
use App\Application\Contracts\Catalog\ImageQualityReportQueryRepositoryInterface;
use App\Application\Contracts\Catalog\OffersFilterQueryRepositoryInterface;
use App\Application\Contracts\Catalog\ProductExtraDataRepositoryInterface;
use App\Application\Contracts\Catalog\ProductImageFileInspectorInterface;
use App\Application\Contracts\Catalog\ProductImageImportRepositoryInterface;
use App\Application\Contracts\Catalog\ProductImageMasterStorageInterface;
use App\Application\Contracts\Catalog\ProductImageQueryRepositoryInterface;
use App\Application\Contracts\Catalog\ProductImageRemovalRepositoryInterface;
use App\Application\Contracts\Catalog\ProductImageRepositoryInterface;
use App\Application\Contracts\Catalog\ProductImageShopCopyMakerInterface;
use App\Application\Contracts\Catalog\ProductImageShopCopyStorageInterface;
use App\Application\Contracts\Catalog\ProductImageUploadRepositoryInterface;
use App\Application\Contracts\Catalog\ProductListFragmentBodyRendererInterface;
use App\Application\Contracts\Catalog\ProductListFragmentStoreInterface;
use App\Application\Contracts\Catalog\ProductListReaderInterface;
use App\Application\Contracts\Catalog\ProductPopularityRankingSnapshotRepositoryInterface;
use App\Application\Contracts\Catalog\ProductProfitExceptionQueryRepositoryInterface;
use App\Application\Contracts\Catalog\ProductProfitReportQueryRepositoryInterface;
use App\Application\Contracts\Catalog\ProductSortOrderQueryRepositoryInterface;
use App\Application\Contracts\Catalog\ProductViewQueryRepositoryInterface;
use App\Application\Contracts\Catalog\RatingFilterQueryRepositoryInterface;
use App\Application\Contracts\Catalog\RelatedProductsAlgorithmParamsRepositoryInterface;
use App\Application\Contracts\Catalog\RelatedProductsQueryRepositoryInterface;
use App\Application\Contracts\Catalog\ShippingOffersFilterQueryRepositoryInterface;
use App\Application\Contracts\Catalog\ShippingOptionsFilterQueryRepositoryInterface;
use App\Application\Contracts\Catalog\SkuPopularityRankingSnapshotRepositoryInterface;
use App\Application\Contracts\Catalog\StaleProductImageQueryRepositoryInterface;
use App\Application\Contracts\Catalog\VariationQueryRepositoryInterface;
use App\Application\Contracts\Catalog\VatReliefFilterQueryRepositoryInterface;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Infrastructure\Catalog\CustomFields\Repositories\EloquentCustomFieldGeneralSettingsRepository;
use App\Infrastructure\Catalog\CustomFields\Repositories\EloquentCustomFieldProductSettingsRepository;
use App\Infrastructure\Catalog\Dispatchers\QueuedCatalogSyncDispatcher;
use App\Infrastructure\Catalog\Product\Mappers\ProductVariationViewModelMapper;
use App\Infrastructure\Catalog\Product\Repositories\EloquentProductExtraDataRepository;
use App\Infrastructure\Catalog\Product\Repositories\EloquentProductImageImportRepository;
use App\Infrastructure\Catalog\Product\Repositories\EloquentProductImageRemovalRepository;
use App\Infrastructure\Catalog\Product\Repositories\EloquentProductImageRepository;
use App\Infrastructure\Catalog\Product\Repositories\EloquentProductImageUploadRepository;
use App\Infrastructure\Catalog\Product\Repositories\EloquentVariationQueryRepository;
use App\Infrastructure\Catalog\Queries\ProductList\PostgresProductListFragmentStore;
use App\Infrastructure\Catalog\Queries\ProductList\ProductListQueryRepository;
use App\Infrastructure\Catalog\Repositories\AdsExcludeLabelQueryRepository;
use App\Infrastructure\Catalog\Repositories\AvailabilityFilterQueryRepository;
use App\Infrastructure\Catalog\Repositories\BestSellersRankingStateQueryRepository;
use App\Infrastructure\Catalog\Repositories\CreditProductPopularityRankingSnapshotRepository;
use App\Infrastructure\Catalog\Repositories\ImageQualityReportQueryRepository;
use App\Infrastructure\Catalog\Repositories\OffersFilterQueryRepository;
use App\Infrastructure\Catalog\Repositories\ProductImageQueryRepository;
use App\Infrastructure\Catalog\Repositories\ProductPopularityRankingSnapshotRepository;
use App\Infrastructure\Catalog\Repositories\ProductProfitExceptionQueryRepository;
use App\Infrastructure\Catalog\Repositories\ProductProfitReportQueryRepository;
use App\Infrastructure\Catalog\Repositories\ProductSortOrderQueryRepository;
use App\Infrastructure\Catalog\Repositories\ProductViewQueryRepository;
use App\Infrastructure\Catalog\Repositories\RatingFilterQueryRepository;
use App\Infrastructure\Catalog\Repositories\RelatedProductsAlgorithmParamsRepository;
use App\Infrastructure\Catalog\Repositories\RelatedProductsQueryRepository;
use App\Infrastructure\Catalog\Repositories\ShippingOffersFilterQueryRepository;
use App\Infrastructure\Catalog\Repositories\ShippingOptionsFilterQueryRepository;
use App\Infrastructure\Catalog\Repositories\SkuPopularityRankingSnapshotRepository;
use App\Infrastructure\Catalog\Repositories\StaleProductImageQueryRepository;
use App\Infrastructure\Catalog\Repositories\VatReliefFilterQueryRepository;
use App\Infrastructure\Imaging\VipsProductImageFileInspector;
use App\Infrastructure\Imaging\VipsProductImageShopCopyMaker;
use App\Infrastructure\Storage\R2ProductImageMasterStorage;
use App\Infrastructure\Storage\R2ProductImageShopCopyStorage;
use App\Presentation\Http\Api\Responses\ProductListFragmentBodyFactory;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\ServiceProvider;
use Override;

final class CatalogServiceProvider extends ServiceProvider implements DeferrableProvider
{
    #[Override]
    public function register(): void
    {
        $this->registerRepositories();
        $this->registerBestSellersBindings();
        $this->registerRelatedProductsRepositories();
        $this->registerCustomFieldSettingsRepositories();
        $this->registerProductListBindings();
        $this->app->scoped(ProductProfitReportQueryRepositoryInterface::class, ProductProfitReportQueryRepository::class);
        $this->app->scoped(ProductProfitExceptionQueryRepositoryInterface::class, ProductProfitExceptionQueryRepository::class);
        $this->app->scoped(AdsExcludeLabelQueryRepositoryInterface::class, AdsExcludeLabelQueryRepository::class);
        $this->app->scoped(
            AdsExcludeRuleParams::class,
            static fn(): AdsExcludeRuleParams => AdsExcludeRuleParams::fromConfig(\config('catalog.ads_exclude')),
        );

        $this->app->scoped(
            CatalogSyncDispatcherInterface::class,
            QueuedCatalogSyncDispatcher::class,
        );
    }

    /** @return list<class-string> */
    #[Override]
    public function provides(): array
    {
        return [
            BestSellersRankingStateQueryRepositoryInterface::class,
            RatingFilterQueryRepositoryInterface::class,
            VatReliefFilterQueryRepositoryInterface::class,
            OffersFilterQueryRepositoryInterface::class,
            ShippingOffersFilterQueryRepositoryInterface::class,
            ShippingOptionsFilterQueryRepositoryInterface::class,
            AvailabilityFilterQueryRepositoryInterface::class,
            CatalogSyncDispatcherInterface::class,
            CustomFieldGeneralSettingsRepositoryInterface::class,
            CustomFieldProductSettingsRepositoryInterface::class,
            ProductExtraDataRepositoryInterface::class,
            ProductImageFileInspectorInterface::class,
            ProductImageImportRepositoryInterface::class,
            ProductImageMasterStorageInterface::class,
            ProductImageQueryRepositoryInterface::class,
            ProductImageRemovalRepositoryInterface::class,
            ProductImageRepositoryInterface::class,
            ProductImageShopCopyMakerInterface::class,
            ProductImageShopCopyStorageInterface::class,
            ProductImageUploadRepositoryInterface::class,
            StaleProductImageQueryRepositoryInterface::class,
            ImageQualityReportQueryRepositoryInterface::class,
            ProductPopularityRankingSnapshotRepositoryInterface::class,
            CreditProductPopularityRankingSnapshotRepositoryInterface::class,
            SkuPopularityRankingSnapshotRepositoryInterface::class,
            ProductSortOrderQueryRepositoryInterface::class,
            RelatedProductsAlgorithmParamsRepositoryInterface::class,
            RelatedProductsQueryRepositoryInterface::class,
            ProductViewQueryRepositoryInterface::class,
            VariationQueryRepositoryInterface::class,
            ProductVariationViewModelMapper::class,
            ProductListReaderInterface::class,
            ProductListFragmentStoreInterface::class,
            ProductListFragmentBodyRendererInterface::class,
            ProductProfitReportQueryRepositoryInterface::class,
            ProductProfitExceptionQueryRepositoryInterface::class,
            AdsExcludeLabelQueryRepositoryInterface::class,
            AdsExcludeRuleParams::class,
        ];
    }

    private function registerProductListBindings(): void
    {
        $this->app->scoped(ProductListReaderInterface::class, ProductListQueryRepository::class);
        $this->app->scoped(ProductListFragmentStoreInterface::class, PostgresProductListFragmentStore::class);
        $this->app->scoped(ProductListFragmentBodyRendererInterface::class, ProductListFragmentBodyFactory::class);

        $this->app->when(ProductListQueryRepository::class)
            ->needs('$release')
            ->give(static function (): string {
                $release = \config('catalog.list_fragments.release');

                if (! \is_string($release) || $release === '') {
                    throw new InvalidConfigurationException(
                        'catalog.list_fragments.release',
                        'RAILWAY_GIT_COMMIT_SHA must be set outside local and testing environments',
                    );
                }

                return $release;
            });
    }

    private function registerRepositories(): void
    {
        $this->registerProductAttributeFilterRepositories();
        $this->registerShippingFilterRepositories();
        $this->registerSortOrderRepositories();
        $this->registerBestSellersRepositories();
        $this->registerPopularitySnapshotRepositories();
        $this->registerProductRepositories();
        $this->registerProductImageServices();
    }

    private function registerProductImageServices(): void
    {
        $this->app->scoped(ProductImageRepositoryInterface::class, EloquentProductImageRepository::class);
        $this->app->scoped(ProductImageImportRepositoryInterface::class, EloquentProductImageImportRepository::class);
        $this->app->scoped(ProductImageUploadRepositoryInterface::class, EloquentProductImageUploadRepository::class);
        $this->app->scoped(ProductImageRemovalRepositoryInterface::class, EloquentProductImageRemovalRepository::class);
        $this->app->scoped(ProductImageQueryRepositoryInterface::class, ProductImageQueryRepository::class);
        $this->app->scoped(StaleProductImageQueryRepositoryInterface::class, StaleProductImageQueryRepository::class);
        $this->app->scoped(ImageQualityReportQueryRepositoryInterface::class, ImageQualityReportQueryRepository::class);
        $this->app->scoped(ProductImageFileInspectorInterface::class, VipsProductImageFileInspector::class);
        $this->app->scoped(ProductImageMasterStorageInterface::class, R2ProductImageMasterStorage::class);
        $this->app->scoped(ProductImageShopCopyMakerInterface::class, VipsProductImageShopCopyMaker::class);
        $this->app->scoped(ProductImageShopCopyStorageInterface::class, R2ProductImageShopCopyStorage::class);
    }

    private function registerProductRepositories(): void
    {
        $this->app->scoped(
            ProductExtraDataRepositoryInterface::class,
            EloquentProductExtraDataRepository::class,
        );

        $this->app->scoped(
            VariationQueryRepositoryInterface::class,
            EloquentVariationQueryRepository::class,
        );

        $this->app->scoped(ProductVariationViewModelMapper::class);
    }

    private function registerPopularitySnapshotRepositories(): void
    {
        $this->app->scoped(
            ProductPopularityRankingSnapshotRepositoryInterface::class,
            ProductPopularityRankingSnapshotRepository::class,
        );

        $this->app->scoped(
            CreditProductPopularityRankingSnapshotRepositoryInterface::class,
            CreditProductPopularityRankingSnapshotRepository::class,
        );

        $this->app->scoped(
            SkuPopularityRankingSnapshotRepositoryInterface::class,
            SkuPopularityRankingSnapshotRepository::class,
        );
    }

    private function registerBestSellersRepositories(): void
    {
        $this->app->scoped(
            BestSellersRankingStateQueryRepositoryInterface::class,
            BestSellersRankingStateQueryRepository::class,
        );
    }

    private function registerBestSellersBindings(): void
    {
        $this->app->when(SyncBestSellersCategoryUseCase::class)
            ->needs('$bestSellersLimit')
            ->give(static fn(): int => self::resolveNumericConfig('shopwired.best_sellers_limit'));

        $this->app->when(SyncBestSellersCategoryUseCase::class)
            ->needs('$bestSellersCategoryId')
            ->give(static fn(): int => self::resolveNumericConfig('shopwired.best_sellers_category_id'));
    }

    private function registerSortOrderRepositories(): void
    {
        $this->app->scoped(
            ProductSortOrderQueryRepositoryInterface::class,
            ProductSortOrderQueryRepository::class,
        );
    }

    private function registerProductAttributeFilterRepositories(): void
    {
        $this->app->scoped(
            RatingFilterQueryRepositoryInterface::class,
            RatingFilterQueryRepository::class,
        );
        $this->app->scoped(
            VatReliefFilterQueryRepositoryInterface::class,
            VatReliefFilterQueryRepository::class,
        );
        $this->app->scoped(
            OffersFilterQueryRepositoryInterface::class,
            OffersFilterQueryRepository::class,
        );
        $this->app->scoped(
            AvailabilityFilterQueryRepositoryInterface::class,
            AvailabilityFilterQueryRepository::class,
        );
    }

    private function registerShippingFilterRepositories(): void
    {
        $this->app->scoped(
            ShippingOffersFilterQueryRepositoryInterface::class,
            ShippingOffersFilterQueryRepository::class,
        );
        $this->app->scoped(
            ShippingOptionsFilterQueryRepositoryInterface::class,
            ShippingOptionsFilterQueryRepository::class,
        );
    }

    private function registerRelatedProductsRepositories(): void
    {
        $this->app->scoped(
            RelatedProductsAlgorithmParamsRepositoryInterface::class,
            RelatedProductsAlgorithmParamsRepository::class,
        );

        $this->app->scoped(
            RelatedProductsQueryRepositoryInterface::class,
            RelatedProductsQueryRepository::class,
        );

        $this->app->scoped(
            ProductViewQueryRepositoryInterface::class,
            ProductViewQueryRepository::class,
        );
    }

    private function registerCustomFieldSettingsRepositories(): void
    {
        $this->app->scoped(
            CustomFieldGeneralSettingsRepositoryInterface::class,
            EloquentCustomFieldGeneralSettingsRepository::class,
        );

        $this->app->scoped(
            CustomFieldProductSettingsRepositoryInterface::class,
            EloquentCustomFieldProductSettingsRepository::class,
        );
    }

    private static function resolveNumericConfig(string $key): int
    {
        $value = \config($key);

        if (! \is_numeric($value)) {
            throw new InvalidConfigurationException($key, "{$key} must be a numeric value");
        }

        return (int) $value;
    }
}
