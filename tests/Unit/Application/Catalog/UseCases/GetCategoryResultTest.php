<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Catalog\UseCases;

use App\Application\Catalog\UseCases\GetCategoryResult;
use App\Domain\Catalog\Category\Enums\CategoryInclude;
use App\Domain\Catalog\Category\ValueObjects\CategoryLinks;
use App\Domain\Catalog\Category\ValueObjects\CategoryView;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(GetCategoryResult::class)]
final class GetCategoryResultTest extends TestCase
{
    #[Test]
    public function constructor_holds_category_and_includes_correctly(): void
    {
        $category = self::buildCategoryView();
        $includes = [CategoryInclude::CustomFields, CategoryInclude::Description];

        $result = new GetCategoryResult(category: $category, includes: $includes, customFields: null);

        self::assertSame($category, $result->category);
        self::assertSame($includes, $result->includes);
    }

    #[Test]
    public function has_include_returns_true_when_include_is_present(): void
    {
        $result = new GetCategoryResult(
            category: self::buildCategoryView(),
            includes: [CategoryInclude::CustomFields, CategoryInclude::Description],
            customFields: null,
        );

        self::assertTrue($result->hasInclude(CategoryInclude::CustomFields));
        self::assertTrue($result->hasInclude(CategoryInclude::Description));
    }

    #[Test]
    public function has_include_returns_false_when_include_is_absent(): void
    {
        $result = new GetCategoryResult(
            category: self::buildCategoryView(),
            includes: [CategoryInclude::CustomFields],
            customFields: null,
        );

        self::assertFalse($result->hasInclude(CategoryInclude::Description));
    }

    #[Test]
    public function has_include_returns_false_when_includes_list_is_empty(): void
    {
        $result = new GetCategoryResult(
            category: self::buildCategoryView(),
            includes: [],
            customFields: null,
        );

        self::assertFalse($result->hasInclude(CategoryInclude::CustomFields));
    }

    private static function buildCategoryView(): CategoryView
    {
        return new CategoryView(
            id: IntId::from(1),
            title: 'Test Category',
            slug: 'test-category',
            links: new CategoryLinks(
                publicUrl: '/categories/test-category',
                editWebsiteUrl: 'https://admin.myshopwired.uk/business/manage-ecommerce-add-category/1',
            ),
            active: true,
            featured: false,
            sortOrder: 1,
            metaTitle: null,
            metaDescription: null,
            image: null,
            createdAt: new DateTimeImmutable('2025-01-01'),
        );
    }
}
