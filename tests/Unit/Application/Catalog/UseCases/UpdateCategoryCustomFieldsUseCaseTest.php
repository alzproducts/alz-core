<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Catalog\UseCases;

use App\Application\Catalog\UseCases\RefreshCategoryViewUseCase;
use App\Application\Catalog\UseCases\UpdateCategoryCustomFieldsUseCase;
use App\Application\Contracts\Shopwired\CategoryClientInterface;
use App\Application\Contracts\Shopwired\CategoryRepositoryInterface;
use App\Application\Contracts\Shopwired\CategoryUpdateClientInterface;
use App\Application\Contracts\Shopwired\CustomFieldValueFactoryInterface;
use App\Domain\Catalog\Category\ValueObjects\Category;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Tests\TestCase;

#[CoversClass(UpdateCategoryCustomFieldsUseCase::class)]
final class UpdateCategoryCustomFieldsUseCaseTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private const int CATEGORY_ID = 42;

    private const array RAW_FIELDS = ['colour' => 'Blue'];

    private CategoryUpdateClientInterface&MockInterface $updateClient;

    private CategoryClientInterface&MockInterface $client;

    private CategoryRepositoryInterface&MockInterface $repository;

    private UpdateCategoryCustomFieldsUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $valueFactory = Mockery::mock(CustomFieldValueFactoryInterface::class);
        $valueFactory->shouldReceive('fromRawFields')->with(self::RAW_FIELDS)->andReturn(CustomFieldValueList::empty());
        $this->updateClient = Mockery::mock(CategoryUpdateClientInterface::class);
        $this->client = Mockery::mock(CategoryClientInterface::class);
        $this->repository = Mockery::mock(CategoryRepositoryInterface::class);

        $this->useCase = new UpdateCategoryCustomFieldsUseCase(
            $valueFactory,
            $this->updateClient,
            new RefreshCategoryViewUseCase($this->client, $this->repository, new NullLogger()),
            new NullLogger(),
        );
    }

    #[Test]
    public function refreshes_the_category_after_the_update(): void
    {
        $category = self::makeCategory();

        $this->updateClient->expects('updateCustomFields')->with(self::CATEGORY_ID, self::RAW_FIELDS)->globally()->ordered();
        $this->client->expects('getCategoryById')->with(self::CATEGORY_ID)->andReturn($category)->globally()->ordered();
        $this->repository->expects('save')->with($category)->globally()->ordered();

        $this->useCase->execute(IntId::from(self::CATEGORY_ID), self::RAW_FIELDS);
    }

    #[Test]
    public function does_not_refresh_the_category_when_the_update_fails(): void
    {
        $this->updateClient->expects('updateCustomFields')
            ->andThrow(new ResourceNotAvailableException('ShopWired', 'Category', self::CATEGORY_ID));
        $this->client->shouldNotReceive('getCategoryById');
        $this->repository->shouldNotReceive('save');

        $this->expectException(ResourceNotAvailableException::class);

        $this->useCase->execute(IntId::from(self::CATEGORY_ID), self::RAW_FIELDS);
    }

    private static function makeCategory(): Category
    {
        return new Category(
            id: self::CATEGORY_ID,
            createdAt: new DateTimeImmutable('2024-01-01'),
            title: 'Test Category',
            description: null,
            description2: null,
            slug: 'test-category',
            url: 'https://example.com/category/test-category',
            active: true,
            featured: false,
            tradeOnly: false,
            sortOrder: 0,
            metaTitle: null,
            metaDescription: null,
            metaKeywords: null,
            metaNoIndex: false,
        );
    }
}
