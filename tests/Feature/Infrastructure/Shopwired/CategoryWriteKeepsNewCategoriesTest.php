<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductFieldUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Application\Shopwired\CategoryMembership\UseCases\UpdateProductCategoryMembershipUseCase;
use App\Application\Shopwired\SaleManagement\UseCases\AddProductToSaleUseCase;
use App\Application\Shopwired\SaleManagement\UseCases\RemoveProductFromSaleUseCase;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Exceptions\SaleAppliedWithoutSettingsException;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductFieldUpdate;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Middleware\ProductCategoryWriteLock;
use App\Infrastructure\Jobs\Shopwired\UpdateProductCategoryMembershipJob;
use App\Infrastructure\Jobs\Shopwired\UpdateShopwiredAddToSaleJob;
use App\Infrastructure\Jobs\Shopwired\UpdateShopwiredRemoveFromSaleJob;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Support\Facades\Config;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(AddProductToSaleUseCase::class)]
#[CoversClass(RemoveProductFromSaleUseCase::class)]
#[CoversClass(UpdateProductCategoryMembershipUseCase::class)]
#[CoversClass(ProductCategoryWriteLock::class)]
#[CoversClass(UpdateProductCategoryMembershipJob::class)]
#[CoversClass(UpdateShopwiredAddToSaleJob::class)]
#[CoversClass(UpdateShopwiredRemoveFromSaleJob::class)]
final class CategoryWriteKeepsNewCategoriesTest extends TestCase
{
    use DatabaseTransactions;

    private const int PRODUCT_ID = 2_147_450_001;

    private const int OTHER_PRODUCT_ID = 2_147_450_002;

    private const int SHOP_CATEGORY = 5;

    private const int CATEGORY_ADDED_IN_SHOPWIRED = 9;

    private const int BEST_SELLERS_CATEGORY = 10;

    /** @var list<int> */
    private array $shopwiredCategories = [];

    /** @var list<AbstractJob> */
    private array $ran = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $products = Mockery::mock(ProductClientInterface::class);
        $products->allows('getProductById')->andReturnUsing(fn(): Product => self::product($this->shopwiredCategories));
        $this->app->instance(ProductClientInterface::class, $products);

        $fields = Mockery::mock(ProductFieldUpdateClientInterface::class);
        $fields->allows('update')->andReturnUsing(function (int $productId, ProductFieldUpdate $update): void {
            $this->shopwiredCategories = $update->value;
        });
        $this->app->instance(ProductFieldUpdateClientInterface::class, $fields);
        $this->app->instance(ProductUpdateClientInterface::class, Mockery::mock(ProductUpdateClientInterface::class)->shouldIgnoreMissing());

        $this->givenSyncedCategories([self::SHOP_CATEGORY]);
    }

    #[Test]
    public function putting_a_product_on_sale_keeps_a_category_just_added_in_shopwired(): void
    {
        $this->shopwiredCategories[] = self::CATEGORY_ADDED_IN_SHOPWIRED;

        $this->addToSale();

        self::assertContains(self::CATEGORY_ADDED_IN_SHOPWIRED, $this->shopwiredCategories);
    }

    #[Test]
    public function putting_a_product_on_sale_keeps_the_category_our_own_previous_job_added(): void
    {
        $this->app->make(UpdateProductCategoryMembershipUseCase::class)
            ->execute(IntId::from(self::PRODUCT_ID), [IntId::from(self::BEST_SELLERS_CATEGORY)], []);

        $this->addToSale();

        self::assertContains(self::BEST_SELLERS_CATEGORY, $this->shopwiredCategories);
    }

    #[Test]
    public function taking_a_product_off_sale_keeps_a_category_just_added_in_shopwired(): void
    {
        $saleCategory = Config::integer('shopwired.sale_category_id');
        $this->givenSyncedCategories([self::SHOP_CATEGORY, $saleCategory]);
        $this->shopwiredCategories[] = self::CATEGORY_ADDED_IN_SHOPWIRED;

        $this->app->make(RemoveProductFromSaleUseCase::class)->execute(IntId::from(self::PRODUCT_ID));

        self::assertSame([self::SHOP_CATEGORY, self::CATEGORY_ADDED_IN_SHOPWIRED], $this->shopwiredCategories);
    }

    #[Test]
    public function a_category_membership_update_keeps_a_category_just_added_in_shopwired(): void
    {
        $this->shopwiredCategories[] = self::CATEGORY_ADDED_IN_SHOPWIRED;

        $this->app->make(UpdateProductCategoryMembershipUseCase::class)
            ->execute(IntId::from(self::PRODUCT_ID), [IntId::from(self::BEST_SELLERS_CATEGORY)], [IntId::from(self::SHOP_CATEGORY)]);

        self::assertSame([self::CATEGORY_ADDED_IN_SHOPWIRED, self::BEST_SELLERS_CATEGORY], $this->shopwiredCategories);
    }

    /** @return iterable<string, array{AbstractJob}> */
    public static function categoryWritingJobs(): iterable
    {
        yield 'category membership' => [self::membershipJob(self::PRODUCT_ID)];
        yield 'add to sale' => [new UpdateShopwiredAddToSaleJob(IntId::from(self::PRODUCT_ID))];
        yield 'remove from sale' => [new UpdateShopwiredRemoveFromSaleJob(IntId::from(self::PRODUCT_ID))];
    }

    #[Test]
    #[DataProvider('categoryWritingJobs')]
    public function a_category_write_waits_while_another_one_runs_for_the_same_product(AbstractJob $waiting): void
    {
        $running = self::membershipJob(self::PRODUCT_ID);

        $this->runThroughMiddleware($running, fn() => $this->runThroughMiddleware($waiting));

        self::assertSame([$running], $this->ran);
        $waiting->assertReleased();
        $running->assertNotReleased();
    }

    #[Test]
    public function category_writes_for_different_products_run_in_parallel(): void
    {
        $first = self::membershipJob(self::PRODUCT_ID);
        $second = self::membershipJob(self::OTHER_PRODUCT_ID);

        $this->runThroughMiddleware($first, fn() => $this->runThroughMiddleware($second));

        self::assertSame([$first, $second], $this->ran);
    }

    private static function membershipJob(int $productId): UpdateProductCategoryMembershipJob
    {
        return new UpdateProductCategoryMembershipJob(IntId::from($productId), [IntId::from(self::BEST_SELLERS_CATEGORY)], []);
    }

    private function runThroughMiddleware(AbstractJob $job, ?callable $whileRunning = null): void
    {
        $job->withFakeQueueInteractions();

        new Pipeline($this->app)
            ->send($job)
            ->through($job->middleware())
            ->then(function (AbstractJob $job) use ($whileRunning): void {
                $this->ran[] = $job;

                if ($whileRunning !== null) {
                    $whileRunning();
                }
            });
    }

    /** @param list<int> $categoryIds */
    private function givenSyncedCategories(array $categoryIds): void
    {
        $this->shopwiredCategories = $categoryIds;
        $this->app->make(ProductRepositoryInterface::class)->save(self::product($categoryIds));
    }

    private function addToSale(): void
    {
        try {
            $this->app->make(AddProductToSaleUseCase::class)->execute(IntId::from(self::PRODUCT_ID));
        } catch (SaleAppliedWithoutSettingsException) {
            // intentional: thrown after both writes, as this product has no sale settings row.
        }
    }

    /** @param list<int> $categoryIds */
    private static function product(array $categoryIds): Product
    {
        return new Product(
            id: self::PRODUCT_ID,
            sku: 'CATEGORY-WRITE',
            gtin: null,
            title: 'Category write product',
            description: null,
            slug: 'category-write-product',
            url: 'https://example.com/category-write',
            price: 20.0,
            costPrice: null,
            salePrice: 15.0,
            comparePrice: null,
            stock: 1,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            weight: null,
            metaTitle: null,
            metaDescription: null,
            categoryIds: $categoryIds,
            variations: [],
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
}
