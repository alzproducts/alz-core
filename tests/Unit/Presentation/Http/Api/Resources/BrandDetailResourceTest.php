<?php

declare(strict_types=1);

namespace Tests\Unit\Presentation\Http\Api\Resources;

use App\Application\Catalog\UseCases\GetBrandResult;
use App\Domain\Access\ValueObjects\AuthenticatedUser;
use App\Domain\Catalog\Brand\Enums\BrandInclude;
use App\Domain\Catalog\Brand\ValueObjects\BrandLinks;
use App\Domain\Catalog\Brand\ValueObjects\BrandView;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\ValueObjects\IntId;
use App\Presentation\Http\Api\Resources\BrandDetailResource;
use DateTimeImmutable;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(BrandDetailResource::class)]
final class BrandDetailResourceTest extends TestCase
{
    #[Test]
    public function it_includes_description2_when_description_include_is_present(): void
    {
        $brand = self::buildBrandView(description: 'Primary', description2: '<p>Secondary</p>');
        $result = new GetBrandResult(brand: $brand, includes: [BrandInclude::Description], description2AdminOnly: false);

        $data = (new BrandDetailResource($result, CustomFieldValueList::empty()))->toArray(Request::create('/'));

        self::assertArrayHasKey('description2', $data);
        self::assertSame('<p>Secondary</p>', $data['description2']);
    }

    #[Test]
    public function it_includes_null_description2_when_brand_has_no_secondary_description(): void
    {
        $brand = self::buildBrandView(description: 'Primary', description2: null);
        $result = new GetBrandResult(brand: $brand, includes: [BrandInclude::Description], description2AdminOnly: false);

        $data = (new BrandDetailResource($result, CustomFieldValueList::empty()))->toArray(Request::create('/'));

        self::assertArrayHasKey('description2', $data);
        self::assertNull($data['description2']);
    }

    #[Test]
    public function it_excludes_description2_when_description_include_is_absent(): void
    {
        $brand = self::buildBrandView(description2: '<p>Secondary</p>');
        $result = new GetBrandResult(brand: $brand, includes: [], description2AdminOnly: false);

        $data = (new BrandDetailResource($result, CustomFieldValueList::empty()))->toArray(Request::create('/'));

        self::assertArrayNotHasKey('description', $data);
        self::assertArrayNotHasKey('description2', $data);
    }

    #[Test]
    public function it_hides_an_admin_only_description2_from_a_caller_outside_the_admin_area_tier(): void
    {
        $result = new GetBrandResult(
            brand: self::buildBrandView(description: 'Primary', description2: '<p>Secondary</p>'),
            includes: [BrandInclude::Description],
            description2AdminOnly: true,
        );

        $standard = (new BrandDetailResource($result, CustomFieldValueList::empty()))->toArray(self::requestAs('standard'));
        $anonymous = (new BrandDetailResource($result, CustomFieldValueList::empty()))->toArray(Request::create('/'));
        $manager = (new BrandDetailResource($result, CustomFieldValueList::empty()))->toArray(self::requestAs('manager'));

        self::assertSame('Primary', $standard['description']);
        self::assertArrayNotHasKey('description2', $standard);
        self::assertArrayNotHasKey('description2', $anonymous);
        self::assertSame('<p>Secondary</p>', $manager['description2']);
    }

    private static function requestAs(string $roleName): Request
    {
        $request = Request::create('/');
        $request->attributes->set(AuthenticatedUser::REQUEST_ATTRIBUTE, new AuthenticatedUser(
            id: '00000000-0000-4000-8000-000000000001',
            email: 'user@example.com',
            isApproved: true,
            roleName: $roleName,
        ));

        return $request;
    }

    private static function buildBrandView(
        ?string $description = null,
        ?string $description2 = null,
    ): BrandView {
        return new BrandView(
            id: IntId::from(1),
            title: 'Test Brand',
            slug: 'test-brand',
            links: new BrandLinks(
                publicUrl: '/brands/test-brand',
                editWebsiteUrl: 'https://admin.myshopwired.uk/business/manage-ecommerce-add-brand/1',
            ),
            active: true,
            featured: false,
            sortOrder: 1,
            metaTitle: null,
            metaDescription: null,
            image: null,
            createdAt: new DateTimeImmutable('2025-01-01'),
            description: $description,
            description2: $description2,
        );
    }
}
