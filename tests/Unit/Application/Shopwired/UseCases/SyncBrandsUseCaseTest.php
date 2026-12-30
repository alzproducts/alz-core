<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\UseCases;

use App\Application\Contracts\Shopwired\BrandClientInterface;
use App\Application\Contracts\Shopwired\BrandRepositoryInterface;
use App\Application\Results\SaveManyResult;
use App\Application\Shopwired\UseCases\SyncBrandsUseCase;
use App\Domain\Catalog\Brand\ValueObjects\Brand;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Tests\TestCase;

#[CoversClass(SyncBrandsUseCase::class)]
final class SyncBrandsUseCaseTest extends TestCase
{
    private BrandClientInterface&MockInterface $client;

    private BrandRepositoryInterface&MockInterface $brands;

    private LoggerInterface&MockInterface $logger;

    private SyncBrandsUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Mockery::mock(BrandClientInterface::class);
        $this->brands = Mockery::mock(BrandRepositoryInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class);
        $this->logger->allows('info');
        $this->logger->allows('debug');

        $this->useCase = new SyncBrandsUseCase($this->client, $this->brands, $this->logger);
    }

    #[Test]
    public function saves_every_brand_shopwired_lists(): void
    {
        $listed = [self::brand(1), self::brand(2)];
        $this->client->expects('listAllBrands')->andReturn($listed);
        $this->brands->expects('saveMany')->with($listed)->andReturn(SaveManyResult::success(2));
        $this->logger->shouldNotReceive('error');

        $result = $this->useCase->execute();

        self::assertSame([2, 2, 0, []], [$result->fetched, $result->saved, $result->failed, $result->failedReferences]);
    }

    #[Test]
    public function an_empty_brand_list_from_shopwired_is_refused_and_nothing_is_saved(): void
    {
        $this->client->expects('listAllBrands')->andReturn([]);
        $this->brands->shouldNotReceive('saveMany');

        $this->expectException(RuntimeException::class);

        $this->useCase->execute();
    }

    #[Test]
    public function a_brand_that_fails_to_save_is_reported_in_the_result_and_the_log(): void
    {
        $this->client->expects('listAllBrands')->andReturn([self::brand(1), self::brand(2), self::brand(3)]);
        $this->brands->expects('saveMany')->andReturn(new SaveManyResult(succeeded: 2, failed: 1, failedReferences: [3]));
        $this->logger->expects('error')->with('Failed to save some brands to database', ['failed_count' => 1, 'failed_ids' => [3]]);

        $result = $this->useCase->execute();

        self::assertSame([3, 2, 1, [3]], [$result->fetched, $result->saved, $result->failed, $result->failedReferences]);
    }

    private static function brand(int $id): Brand
    {
        return new Brand(
            id: $id,
            createdAt: new DateTimeImmutable('2025-01-01'),
            title: "Brand {$id}",
            description: null,
            slug: "brand-{$id}",
            url: "/brands/brand-{$id}",
            active: true,
            featured: false,
            sortOrder: 1,
            metaTitle: null,
            metaKeywords: null,
            metaDescription: null,
        );
    }
}
