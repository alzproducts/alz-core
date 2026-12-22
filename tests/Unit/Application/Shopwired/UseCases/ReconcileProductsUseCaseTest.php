<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\UseCases;

use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Shopwired\UseCases\ReconcileProductsUseCase;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(ReconcileProductsUseCase::class)]
final class ReconcileProductsUseCaseTest extends TestCase
{
    private ProductClientInterface&MockInterface $productClient;

    private ProductRepositoryInterface&MockInterface $productRepository;

    private LoggerInterface&MockInterface $logger;

    private ReconcileProductsUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->productClient = Mockery::mock(ProductClientInterface::class);
        $this->productRepository = Mockery::mock(ProductRepositoryInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing();

        $this->useCase = new ReconcileProductsUseCase($this->productClient, $this->productRepository, $this->logger);
    }

    #[Test]
    public function aborts_without_deleting_when_the_api_returns_no_products(): void
    {
        $this->givenProducts(api: [], local: [11, 12, 13]);
        $this->productRepository->shouldNotReceive('deleteByExternalIds');
        $this->logger->expects('warning')->with(
            'Product reconciliation aborted: API returned 0 products but local DB has products',
            Mockery::on(static fn(array $context): bool => $context['local_count'] === 3),
        );

        $result = $this->useCase->execute();

        self::assertTrue($result->wasSkipped());
        self::assertSame(0, $result->apiCount);
        self::assertSame(3, $result->localCount);
        self::assertSame([], $result->orphanIds);
    }

    #[Test]
    public function deletes_only_the_local_products_missing_from_shopwired(): void
    {
        $this->givenProducts(api: [11, 13, 99], local: [11, 12, 13, 14]);
        $this->productRepository->expects('deleteByExternalIds')->with([12, 14])->andReturn(2);

        $result = $this->useCase->execute();

        self::assertFalse($result->wasSkipped());
        self::assertSame(3, $result->apiCount);
        self::assertSame(4, $result->localCount);
        self::assertSame(2, $result->orphansFound);
        self::assertSame(2, $result->orphansDeleted);
        self::assertSame([12, 14], $result->orphanIds);
    }

    #[Test]
    public function reports_a_partial_delete_when_fewer_rows_go_than_orphans_found(): void
    {
        $this->givenProducts(api: [11], local: [11, 12, 13]);
        $this->productRepository->expects('deleteByExternalIds')->with([12, 13])->andReturn(1);

        $result = $this->useCase->execute();

        self::assertSame(2, $result->orphansFound);
        self::assertSame(1, $result->orphansDeleted);
        self::assertFalse($result->allOrphansDeleted());
    }

    #[Test]
    public function deletes_nothing_when_every_local_product_is_still_in_shopwired(): void
    {
        $this->givenProducts(api: [13, 11, 12], local: [11, 12]);
        $this->productRepository->shouldNotReceive('deleteByExternalIds');

        $result = $this->useCase->execute();

        self::assertFalse($result->wasSkipped());
        self::assertFalse($result->hasOrphans());
        self::assertSame(3, $result->apiCount);
        self::assertSame(2, $result->localCount);
    }

    #[Test]
    public function two_empty_catalogues_reconcile_without_being_reported_as_skipped(): void
    {
        $this->givenProducts(api: [], local: []);
        $this->productRepository->shouldNotReceive('deleteByExternalIds');
        $this->logger->shouldNotReceive('warning');

        $result = $this->useCase->execute();

        self::assertFalse($result->wasSkipped());
        self::assertSame(0, $result->localCount);
    }

    #[Test]
    public function a_failed_id_fetch_propagates_before_any_delete(): void
    {
        $failure = new ExternalServiceUnavailableException('Shopwired');
        $this->productClient->expects('getAllProductIds')->andThrow($failure);
        $this->productRepository->shouldNotReceive('deleteByExternalIds');

        $this->expectExceptionObject($failure);

        $this->useCase->execute();
    }

    /**
     * @param list<int> $api
     * @param list<int> $local
     */
    private function givenProducts(array $api, array $local): void
    {
        $this->productClient->expects('getAllProductIds')->andReturn($api);
        $this->productRepository->expects('getAllExternalIds')->andReturn($local);
    }
}
