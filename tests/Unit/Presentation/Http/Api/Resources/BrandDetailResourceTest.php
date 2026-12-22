<?php

declare(strict_types=1);

namespace Tests\Unit\Presentation\Http\Api\Resources;

use App\Application\Catalog\Services\AdminOnlyFieldLookupService;
use App\Application\Catalog\UseCases\GetBrandResult;
use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Domain\Access\ValueObjects\AuthenticatedUser;
use App\Domain\Catalog\Brand\Enums\BrandInclude;
use App\Domain\Catalog\Brand\ValueObjects\BrandLinks;
use App\Domain\Catalog\Brand\ValueObjects\BrandView;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldGeneralSettings;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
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
        $result = new GetBrandResult(brand: $brand, includes: [BrandInclude::Description]);

        $data = self::resource($result)->toArray(Request::create('/'));

        self::assertArrayHasKey('description2', $data);
        self::assertSame('<p>Secondary</p>', $data['description2']);
    }

    #[Test]
    public function it_includes_null_description2_when_brand_has_no_secondary_description(): void
    {
        $brand = self::buildBrandView(description: 'Primary', description2: null);
        $result = new GetBrandResult(brand: $brand, includes: [BrandInclude::Description]);

        $data = self::resource($result)->toArray(Request::create('/'));

        self::assertArrayHasKey('description2', $data);
        self::assertNull($data['description2']);
    }

    #[Test]
    public function it_excludes_description2_when_description_include_is_absent(): void
    {
        $brand = self::buildBrandView(description2: '<p>Secondary</p>');
        $result = new GetBrandResult(brand: $brand, includes: []);

        $data = self::resource($result)->toArray(Request::create('/'));

        self::assertArrayNotHasKey('description', $data);
        self::assertArrayNotHasKey('description2', $data);
    }

    #[Test]
    public function it_hides_an_admin_only_description2_from_a_caller_outside_the_admin_area_tier(): void
    {
        $result = new GetBrandResult(
            brand: self::buildBrandView(description: 'Primary', description2: '<p>Secondary</p>'),
            includes: [BrandInclude::Description],
        );
        // A field recreated in ShopWired leaves its old row behind, so either row can hide it.
        $resource = self::resource($result, [
            self::brandDefinition(1, 'description_2', adminOnly: false),
            self::brandDefinition(2, 'description_2', adminOnly: true),
        ]);

        $standard = $resource->toArray(self::requestAs('standard'));
        $anonymous = $resource->toArray(Request::create('/'));
        $manager = $resource->toArray(self::requestAs('manager'));

        self::assertSame('Primary', $standard['description']);
        self::assertArrayNotHasKey('description2', $standard);
        self::assertArrayNotHasKey('description2', $anonymous);
        self::assertSame('<p>Secondary</p>', $manager['description2']);
    }

    #[Test]
    public function it_shows_description2_to_a_restricted_caller_when_only_another_field_is_admin_only(): void
    {
        $result = new GetBrandResult(
            brand: self::buildBrandView(description2: '<p>Secondary</p>'),
            includes: [BrandInclude::Description],
        );

        $data = self::resource($result, [
            self::brandDefinition(1, 'description_2', adminOnly: false),
            self::brandDefinition(2, 'secret', adminOnly: true),
        ])->toArray(self::requestAs('standard'));

        self::assertSame('<p>Secondary</p>', $data['description2']);
    }

    /**
     * @param list<ConfiguredFieldDefinition> $brandDefinitions
     */
    private static function resource(GetBrandResult $result, array $brandDefinitions = []): BrandDetailResource
    {
        $repository = self::createStub(CustomFieldRepositoryInterface::class);
        $repository->method('findByItemType')->willReturnMap([[CustomFieldItemType::Brand, $brandDefinitions]]);

        return new BrandDetailResource($result, new AdminOnlyFieldLookupService($repository), CustomFieldValueList::empty());
    }

    private static function brandDefinition(int $id, string $name, bool $adminOnly): ConfiguredFieldDefinition
    {
        return new ConfiguredFieldDefinition(
            internalId: new Uuid(\sprintf('00000000-0000-4000-8000-%012d', $id)),
            base: new CustomFieldDefinition(
                shopwiredId: $id,
                name: $name,
                type: CustomFieldType::Text,
                label: $name,
                itemType: CustomFieldItemType::Brand,
                sortOrder: $id,
                allowedValues: null,
            ),
            generalSettings: new CustomFieldGeneralSettings(
                tooltip: null,
                selectType: null,
                suggestCommonData: null,
                adminOnly: $adminOnly,
                validationRule: null,
            ),
            productSettings: null,
        );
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
