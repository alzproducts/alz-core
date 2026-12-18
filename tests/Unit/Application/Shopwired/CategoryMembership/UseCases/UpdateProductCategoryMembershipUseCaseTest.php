<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\CategoryMembership\UseCases;

use App\Application\Contracts\Shopwired\ProductFieldUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Shopwired\CategoryMembership\UseCases\UpdateProductCategoryMembershipUseCase;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Enums\FreeDeliveryType;
use App\Domain\Catalog\Product\Enums\ProductUpdatableField;
use App\Domain\Catalog\Product\ValueObjects\ProductFieldUpdate;
use App\Domain\Catalog\Product\ValueObjects\ProductLinks;
use App\Domain\Catalog\Product\ValueObjects\ProductView;
use App\Domain\Catalog\Product\ValueObjects\ProductViewMeta;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(UpdateProductCategoryMembershipUseCase::class)]
final class UpdateProductCategoryMembershipUseCaseTest extends TestCase
{
    private const int PRODUCT_ID = 42;

    private ProductRepositoryInterface&MockInterface $productRepo;

    private ProductFieldUpdateClientInterface&MockInterface $fieldUpdateClient;

    private LoggerInterface&MockInterface $logger;

    private UpdateProductCategoryMembershipUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->productRepo = Mockery::mock(ProductRepositoryInterface::class);
        $this->fieldUpdateClient = Mockery::mock(ProductFieldUpdateClientInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing();

        $this->useCase = new UpdateProductCategoryMembershipUseCase(
            $this->productRepo,
            $this->fieldUpdateClient,
            $this->logger,
        );
    }

    #[Test]
    public function sends_the_live_categories_minus_removals_plus_new_additions(): void
    {
        $this->givenLiveCategories([1, 2, 3]);
        $this->expectCategoriesSent([1, 2, 4]);
        $this->logger->expects('info')->with('Updating product category membership', [
            'product_id' => self::PRODUCT_ID,
            'add_count' => 2,
            'remove_count' => 2,
        ]);
        $this->logger->expects('info')->with('UpdateProductCategoryMembership: updated', [
            'product_id' => self::PRODUCT_ID,
            'added' => [4],
            'removed' => [3],
        ]);

        $this->useCase->execute(IntId::from(self::PRODUCT_ID), self::ids(2, 4), self::ids(9, 3));
    }

    #[Test]
    public function skips_the_shopwired_call_when_live_state_already_matches(): void
    {
        $this->givenLiveCategories([1, 2]);
        $this->fieldUpdateClient->shouldNotReceive('update');
        $this->logger->expects('info')->with('UpdateProductCategoryMembership: no-op — live state already matches', [
            'product_id' => self::PRODUCT_ID,
            'requested_adds' => [2],
            'requested_removes' => [7],
        ]);

        $this->useCase->execute(IntId::from(self::PRODUCT_ID), self::ids(2), self::ids(7));
    }

    #[Test]
    public function removes_a_category_without_adding_any(): void
    {
        $this->givenLiveCategories([5, 6, 7]);
        $this->expectCategoriesSent([5, 7]);

        $this->useCase->execute(IntId::from(self::PRODUCT_ID), [], self::ids(6));
    }

    #[Test]
    public function adds_a_category_requested_twice_only_once(): void
    {
        $this->givenLiveCategories([1]);
        $this->expectCategoriesSent([1, 8, 9]);

        $this->useCase->execute(IntId::from(self::PRODUCT_ID), self::ids(8, 8, 9), []);
    }

    #[Test]
    public function removal_wins_for_a_live_id_that_is_both_added_and_removed(): void
    {
        $this->givenLiveCategories([1, 3]);
        $this->expectCategoriesSent([1]);

        $this->useCase->execute(IntId::from(self::PRODUCT_ID), self::ids(3), self::ids(3));
    }

    #[Test]
    public function an_empty_request_is_a_no_op(): void
    {
        $this->givenLiveCategories([1]);
        $this->fieldUpdateClient->shouldNotReceive('update');

        $this->useCase->execute(IntId::from(self::PRODUCT_ID), [], []);
    }

    /**
     * @param list<int> $categoryIds
     */
    private function givenLiveCategories(array $categoryIds): void
    {
        $this->productRepo->expects('findDetailedProductView')
            ->with(Mockery::on(static fn(IntId $id): bool => $id->value === self::PRODUCT_ID))
            ->andReturn(self::productView($categoryIds));
    }

    /**
     * @param list<int> $categoryIds
     */
    private function expectCategoriesSent(array $categoryIds): void
    {
        $this->fieldUpdateClient->expects('update')->with(
            self::PRODUCT_ID,
            Mockery::on(static fn(ProductFieldUpdate $update): bool => $update->field === ProductUpdatableField::Categories
                && $update->value === $categoryIds),
        );
    }

    /**
     * @return list<IntId>
     */
    private static function ids(int ...$ids): array
    {
        return \array_values(\array_map(static fn(int $id): IntId => IntId::from($id), $ids));
    }

    /**
     * @param list<int> $categoryIds
     */
    private static function productView(array $categoryIds): ProductView
    {
        return new ProductView(
            externalId: self::PRODUCT_ID,
            sku: 'SIMPLE',
            gtin: null,
            title: 'Test Product',
            description: null,
            slug: 'test-product',
            links: new ProductLinks(
                publicUrl: 'https://example.com/test-product',
                editWebsiteUrl: 'https://admin.myshopwired.uk/business/manage-ecommerce-add-product/42',
            ),
            price: 10.00,
            costPrice: null,
            salePrice: null,
            rrp: null,
            effectivePrice: 10.00,
            isOnSale: false,
            profitMarginPercent: null,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            metaTitle: null,
            metaDescription: null,
            categoryIds: $categoryIds,
            variations: [],
            images: [],
            customFields: CustomFieldValueList::empty(),
            filters: [],
            sortOrder: null,
            createdAt: new DateTimeImmutable('2024-01-01'),
            updatedAt: new DateTimeImmutable('2024-01-01'),
            meta: new ProductViewMeta([], null, null),
            hasAnySale: false,
            parentAvailableStock: 0,
            parentPhysicalStock: 0,
            derivationVariations: [],
            freeDelivery: FreeDeliveryType::None,
        );
    }
}
