<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Linnworks\UseCases;

use App\Application\Contracts\Linnworks\LinnworksOrderRepositoryInterface;
use App\Application\Contracts\Linnworks\OrderClientInterface;
use App\Application\Contracts\Linnworks\OrderDashboardsClientInterface;
use App\Application\Contracts\Linnworks\OrderRelationRepositoryInterface;
use App\Application\Linnworks\DTOs\LinnworksOrderRelationDTO;
use App\Application\Linnworks\UseCases\BackfillLinnworksOrdersUseCase;
use App\Application\Linnworks\UseCases\SyncOrderRelationsUseCase;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\ValueObjects\Guid;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(SyncOrderRelationsUseCase::class)]
final class SyncOrderRelationsUseCaseTest extends TestCase
{
    private OrderDashboardsClientInterface&MockInterface $client;

    private OrderRelationRepositoryInterface&MockInterface $repository;

    private LoggerInterface&MockInterface $logger;

    private SyncOrderRelationsUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Mockery::mock(OrderDashboardsClientInterface::class);
        $this->repository = Mockery::mock(OrderRelationRepositoryInterface::class);
        $this->logger = Mockery::spy(LoggerInterface::class);
        $refetchOrders = new BackfillLinnworksOrdersUseCase(
            Mockery::mock(OrderClientInterface::class),
            Mockery::mock(LinnworksOrderRepositoryInterface::class),
            $this->logger,
        );
        $this->useCase = new SyncOrderRelationsUseCase($this->client, $this->repository, $refetchOrders, $this->logger);
    }

    #[Test]
    public function it_mirrors_the_fetched_relations_and_logs_the_outcome(): void
    {
        $relations = [
            new LinnworksOrderRelationDTO(
                new Guid('6f1c1a52-1d3e-4a8e-9c1b-0d6f3f1a2b01'),
                new Guid('6f1c1a52-1d3e-4a8e-9c1b-0d6f3f1a2b02'),
                new Guid('6f1c1a52-1d3e-4a8e-9c1b-0d6f3f1a2b03'),
                'SPLIT',
            ),
        ];
        $this->client->expects('getOrderRelations')->andReturn($relations);
        $this->repository->expects('mirror')->with($relations)->andReturn(3);
        $this->repository->expects('uncancelledMergeChildOrderIds')->andReturn([]);

        $this->useCase->execute();

        $this->logger->shouldHaveReceived('info')->with('Linnworks order relation sync completed', [
            'fetched' => 1, 'deleted' => 3, 'merge_children_saved' => 0, 'merge_children_failed' => 0,
        ])->once();
        $this->logger->shouldNotHaveReceived('warning');
    }

    #[Test]
    public function an_empty_response_writes_nothing_and_logs_a_warning(): void
    {
        $this->client->expects('getOrderRelations')->andReturn([]);
        $this->repository->shouldNotReceive('mirror');

        $this->useCase->execute();

        $this->logger->shouldHaveReceived('warning')->with('Linnworks order relation sync skipped: Linnworks returned no relations')->once();
    }

    #[Test]
    public function a_query_failure_writes_nothing(): void
    {
        $this->client->expects('getOrderRelations')->andThrow(new InvalidApiResponseException('Linnworks'));
        $this->repository->shouldNotReceive('mirror');

        $this->expectException(InvalidApiResponseException::class);

        $this->useCase->execute();
    }
}
