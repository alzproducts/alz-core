<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Jobs\Linnworks;

use App\Application\Linnworks\UseCases\SyncStockItemUseCase;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Jobs\Linnworks\SyncStockItemJob;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(SyncStockItemJob::class)]
#[Group('bypass-finals')]
final class SyncStockItemJobTest extends TestCase
{
    private SyncStockItemUseCase&MockInterface $mockUseCase;

    private Guid $stockItemId;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->mockUseCase = Mockery::mock(SyncStockItemUseCase::class);
        $this->stockItemId = new Guid('51d3090b-6a61-4dac-8ef5-b9f6f38082fa');
    }

    #[Test]
    public function it_delegates_to_use_case(): void
    {
        $this->mockUseCase
            ->shouldReceive('execute')
            ->once()
            ->with($this->stockItemId);

        $job = $this->createJob();
        $job->handle($this->mockUseCase);
    }

    private function createJob(): SyncStockItemJob
    {
        return new SyncStockItemJob($this->stockItemId);
    }
}
