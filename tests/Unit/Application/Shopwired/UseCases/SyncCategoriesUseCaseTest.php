<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\UseCases;

use App\Application\Contracts\Shopwired\CategoryClientInterface;
use App\Application\Contracts\Shopwired\CategoryRepositoryInterface;
use App\Application\Results\SaveManyResult;
use App\Application\Shopwired\UseCases\SyncCategoriesUseCase;
use App\Domain\Catalog\Category\ValueObjects\Category;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Tests\TestCase;

#[CoversClass(SyncCategoriesUseCase::class)]
final class SyncCategoriesUseCaseTest extends TestCase
{
    private CategoryClientInterface&MockInterface $client;

    private CategoryRepositoryInterface&MockInterface $categories;

    private LoggerInterface&MockInterface $logger;

    private SyncCategoriesUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Mockery::mock(CategoryClientInterface::class);
        $this->categories = Mockery::mock(CategoryRepositoryInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class);
        $this->logger->allows('info');
        $this->logger->allows('debug');

        $this->useCase = new SyncCategoriesUseCase($this->client, $this->categories, $this->logger);
    }

    #[Test]
    public function saves_every_category_shopwired_lists(): void
    {
        $listed = [self::category(1), self::category(2)];
        $this->client->expects('listAllCategories')->andReturn($listed);
        $this->categories->expects('saveMany')->with($listed)->andReturn(SaveManyResult::success(2));
        $this->logger->shouldNotReceive('error');

        $result = $this->useCase->execute();

        self::assertSame([2, 2, 0, []], [$result->fetched, $result->saved, $result->failed, $result->failedReferences]);
    }

    #[Test]
    public function an_empty_category_list_from_shopwired_is_refused_and_nothing_is_saved(): void
    {
        $this->client->expects('listAllCategories')->andReturn([]);
        $this->categories->shouldNotReceive('saveMany');

        $this->expectException(RuntimeException::class);

        $this->useCase->execute();
    }

    #[Test]
    public function a_category_that_fails_to_save_is_reported_in_the_result_and_the_log(): void
    {
        $this->client->expects('listAllCategories')->andReturn([self::category(1), self::category(2), self::category(3)]);
        $this->categories->expects('saveMany')->andReturn(new SaveManyResult(succeeded: 2, failed: 1, failedReferences: [3]));
        $this->logger->expects('error')->with('Failed to save some categories to database', ['failed_count' => 1, 'failed_ids' => [3]]);

        $result = $this->useCase->execute();

        self::assertSame([3, 2, 1, [3]], [$result->fetched, $result->saved, $result->failed, $result->failedReferences]);
    }

    private static function category(int $id): Category
    {
        return new Category(
            id: $id,
            createdAt: new DateTimeImmutable('2025-01-01'),
            title: "Category {$id}",
            description: null,
            description2: null,
            slug: "category-{$id}",
            url: "/category-{$id}",
            active: true,
            featured: false,
            tradeOnly: false,
            sortOrder: 1,
            metaTitle: null,
            metaDescription: null,
            metaKeywords: null,
            metaNoIndex: false,
        );
    }
}
