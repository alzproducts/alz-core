<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Catalog\UseCases;

use App\Application\Catalog\UseCases\RefreshCategoryViewUseCase;
use App\Application\Catalog\UseCases\UpdateCategoryFieldsUseCase;
use App\Application\Contracts\Shopwired\CategoryClientInterface;
use App\Application\Contracts\Shopwired\CategoryRepositoryInterface;
use App\Application\Contracts\Shopwired\CategoryUpdateClientInterface;
use App\Domain\Catalog\Category\ValueObjects\Category;
use App\Domain\Catalog\Category\ValueObjects\CategoryFieldUpdate;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\UnsupportedFieldException;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tests\TestCase;

#[CoversClass(UpdateCategoryFieldsUseCase::class)]
final class UpdateCategoryFieldsUseCaseTest extends TestCase
{
    private CategoryUpdateClientInterface&MockInterface $fieldUpdateClient;

    private CategoryClientInterface&MockInterface $client;

    private CategoryRepositoryInterface&MockInterface $repository;

    private LoggerInterface&MockInterface $logger;

    private UpdateCategoryFieldsUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->fieldUpdateClient = Mockery::mock(CategoryUpdateClientInterface::class);
        $this->client = Mockery::mock(CategoryClientInterface::class);
        $this->client->shouldReceive('getCategoryById')->andReturn(self::makeCategory())->byDefault();
        $this->repository = Mockery::mock(CategoryRepositoryInterface::class);
        $this->repository->shouldReceive('save')->byDefault();
        $this->logger = Mockery::mock(LoggerInterface::class);
        $this->logger->shouldReceive('info')->byDefault();

        $this->useCase = new UpdateCategoryFieldsUseCase(
            $this->fieldUpdateClient,
            new RefreshCategoryViewUseCase($this->client, $this->repository, new NullLogger()),
            $this->logger,
        );
    }

    #[Test]
    public function maps_all_five_fields_and_delegates_to_client(): void
    {
        $categoryId = IntId::from(3);

        $this->fieldUpdateClient
            ->shouldReceive('update')
            ->once()
            ->withArgs(static function (int $id, CategoryFieldUpdate ...$updates) {
                if ($id !== 3 || \count($updates) !== 5) {
                    return false;
                }

                $byField = [];
                foreach ($updates as $update) {
                    $byField[$update->field->name] = $update->value;
                }

                return $byField === [
                    'Title' => 'Electronics',
                    'Description' => 'All electronic goods',
                    'MetaTitle' => 'SEO Title',
                    'MetaDescription' => 'SEO Description',
                    'Description2' => 'Secondary description',
                ];
            });

        $this->useCase->execute($categoryId, [
            'title' => 'Electronics',
            'description' => 'All electronic goods',
            'meta_title' => 'SEO Title',
            'meta_description' => 'SEO Description',
            'description2' => 'Secondary description',
        ]);
    }

    #[Test]
    public function throws_unsupported_field_exception_on_unknown_field(): void
    {
        $categoryId = IntId::from(3);

        $this->fieldUpdateClient->shouldNotReceive('update');
        $this->client->shouldNotReceive('getCategoryById');

        $this->expectException(UnsupportedFieldException::class);

        $this->useCase->execute($categoryId, ['unknown' => 'val']);
    }

    #[Test]
    public function refreshes_the_category_after_the_update(): void
    {
        $category = self::makeCategory();

        $this->fieldUpdateClient->expects('update')->globally()->ordered();
        $this->client->expects('getCategoryById')->with(3)->andReturn($category)->globally()->ordered();
        $this->repository->expects('save')->with($category)->globally()->ordered();

        $this->useCase->execute(IntId::from(3), ['title' => 'New title']);
    }

    #[Test]
    public function does_not_refresh_when_the_update_fails(): void
    {
        $this->fieldUpdateClient->expects('update')
            ->andThrow(new ResourceNotAvailableException('ShopWired', 'Category', 3));
        $this->client->shouldNotReceive('getCategoryById');
        $this->repository->shouldNotReceive('save');

        $this->expectException(ResourceNotAvailableException::class);

        $this->useCase->execute(IntId::from(3), ['title' => 'New title']);
    }

    private static function makeCategory(): Category
    {
        return new Category(
            id: 3,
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
