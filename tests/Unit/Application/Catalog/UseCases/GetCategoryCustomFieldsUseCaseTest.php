<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Catalog\UseCases;

use App\Application\Catalog\Services\CustomFieldStalenessRecoveryService;
use App\Application\Catalog\UseCases\GetCategoryCustomFieldsUseCase;
use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Application\Contracts\Shopwired\CategoryRepositoryInterface;
use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use App\Domain\Catalog\Category\Enums\CategoryInclude;
use App\Domain\Catalog\Category\ValueObjects\CategoryLinks;
use App\Domain\Catalog\Category\ValueObjects\CategoryView;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\CustomFields\ValueObjects\AbstractCustomFieldValue;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\CustomFields\ValueObjects\StringCustomFieldValue;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Tests\TestCase;

#[CoversClass(GetCategoryCustomFieldsUseCase::class)]
final class GetCategoryCustomFieldsUseCaseTest extends TestCase
{
    private const int CATEGORY_ID = 42;

    private CategoryRepositoryInterface&MockInterface $categories;

    private CustomFieldRepositoryInterface&MockInterface $customFields;

    private ShopwiredSyncDispatcherInterface&MockInterface $dispatcher;

    private GetCategoryCustomFieldsUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->categories = Mockery::mock(CategoryRepositoryInterface::class);
        $this->customFields = Mockery::mock(CustomFieldRepositoryInterface::class);
        $this->dispatcher = Mockery::mock(ShopwiredSyncDispatcherInterface::class);

        $logger = new NullLogger();
        $this->useCase = new GetCategoryCustomFieldsUseCase(
            $this->categories,
            $this->customFields,
            new CustomFieldStalenessRecoveryService($this->dispatcher, $logger),
            $logger,
        );
    }

    #[Test]
    public function returns_every_category_field_in_order_with_null_for_the_unset_ones(): void
    {
        $banner = self::definition(1, 'banner', sortOrder: 1);
        $intro = self::definition(2, 'intro', sortOrder: 0);
        $this->stubCategory(CustomFieldValueList::from([new StringCustomFieldValue($banner, 'Winter sale')]));
        $this->stubDefinitions([$banner, $intro]);

        self::assertSame([['intro', null], ['banner', 'Winter sale']], self::values($this->useCase->execute(self::CATEGORY_ID)));
    }

    #[Test]
    public function a_category_loaded_without_custom_fields_returns_every_field_as_null(): void
    {
        $this->stubCategory(null);
        $this->stubDefinitions([self::definition(1, 'banner', sortOrder: 0)]);

        self::assertSame([['banner', null]], self::values($this->useCase->execute(self::CATEGORY_ID)));
    }

    #[Test]
    public function returns_only_the_requested_fields(): void
    {
        $banner = self::definition(1, 'banner', sortOrder: 0);
        $intro = self::definition(2, 'intro', sortOrder: 1);
        $footer = self::definition(3, 'footer', sortOrder: 2);
        $this->stubCategory(CustomFieldValueList::from([
            new StringCustomFieldValue($banner, 'Winter sale'),
            new StringCustomFieldValue($intro, 'Hello'),
        ]));
        $this->stubDefinitions([$banner, $intro, $footer]);

        self::assertSame(
            [['banner', 'Winter sale'], ['footer', null]],
            self::values($this->useCase->execute(self::CATEGORY_ID, ['banner', 'footer'])),
        );
    }

    #[Test]
    public function a_value_that_no_longer_fits_its_definition_queues_a_definitions_sync_and_still_fails(): void
    {
        $stale = new InvalidCustomFieldValueException('banner', CustomFieldType::Text, 'array', []);
        $this->categories->expects('findCategoryForApi')->andThrow($stale);
        $this->dispatcher->expects('dispatchCustomFieldsSync');

        $this->expectExceptionObject($stale);

        $this->useCase->execute(self::CATEGORY_ID);
    }

    private function stubCategory(?CustomFieldValueList $customFields): void
    {
        $this->categories->expects('findCategoryForApi')
            ->with(Mockery::on(static fn(IntId $id): bool => $id->value === self::CATEGORY_ID), [CategoryInclude::CustomFields])
            ->andReturn(new CategoryView(
                id: IntId::from(self::CATEGORY_ID),
                title: 'Test Category',
                slug: 'test-category',
                links: new CategoryLinks(publicUrl: '/test-category', editWebsiteUrl: 'https://admin.example.test/42'),
                active: true,
                featured: false,
                sortOrder: 1,
                metaTitle: null,
                metaDescription: null,
                image: null,
                createdAt: new DateTimeImmutable('2025-01-01'),
                customFields: $customFields,
            ));
    }

    /**
     * @param list<ConfiguredFieldDefinition> $definitions
     */
    private function stubDefinitions(array $definitions): void
    {
        $this->customFields->expects('findByItemType')->with(CustomFieldItemType::Category)->andReturn($definitions);
    }

    /**
     * @return list<array{string, mixed}>
     */
    private static function values(CustomFieldValueList $fields): array
    {
        return \array_map(static fn(AbstractCustomFieldValue $field): array => [$field->name(), $field->rawValue()], $fields->toList());
    }

    private static function definition(int $id, string $name, int $sortOrder): ConfiguredFieldDefinition
    {
        return new ConfiguredFieldDefinition(
            new Uuid('11111111-2222-3333-4444-555555555555'),
            new CustomFieldDefinition(
                shopwiredId: $id,
                name: $name,
                type: CustomFieldType::Text,
                label: \ucfirst($name),
                itemType: CustomFieldItemType::Category,
                sortOrder: $sortOrder,
                allowedValues: null,
            ),
            null,
            null,
        );
    }
}
