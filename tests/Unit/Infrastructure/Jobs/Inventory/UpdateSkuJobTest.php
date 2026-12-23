<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Jobs\Inventory;

use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Application\Contracts\Linnworks\InventoryUpdateClientInterface;
use App\Application\Contracts\Operations\SkuChangeRepositoryInterface;
use App\Application\Contracts\Shopwired\BasicProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Inventory\Enums\SkuChangeStatus;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\DatabaseUnavailableException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Inventory\SkuUpdateFailedException;
use App\Domain\Inventory\Commands\UpdateSkuCommand;
use App\Domain\Inventory\Enums\SkuUpdateReason;
use App\Domain\Notifications\Events\ManagerAlertEvent;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Jobs\Inventory\UpdateSkuJob;
use ArrayObject;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(UpdateSkuJob::class)]
final class UpdateSkuJobTest extends TestCase
{
    /** @var list<string> */
    private array $ran = [];

    #[Test]
    public function a_second_sku_update_waits_for_the_running_one_then_runs_after_it(): void
    {
        $first = new UpdateSkuJob(UpdateSkuCommand::generated('OLD-1', SkuUpdateReason::Other))->withFakeQueueInteractions();
        $second = new UpdateSkuJob(UpdateSkuCommand::provided('OLD-2', Sku::fromString('NEW-2'), SkuUpdateReason::ShortenLongSku))->withFakeQueueInteractions();

        $this->runThroughMiddleware($first, function () use ($second): void {
            $this->runThroughMiddleware($second);
        });

        self::assertSame(['OLD-1'], $this->ran);
        $second->assertReleased();
        $first->assertNotReleased();

        $retry = new UpdateSkuJob($second->command)->withFakeQueueInteractions();
        $this->runThroughMiddleware($retry);

        self::assertSame(['OLD-1', 'OLD-2'], $this->ran);
        $retry->assertNotReleased();
    }

    /**
     * @return iterable<string, array{?ExternalServiceUnavailableException, SkuChangeStatus}>
     */
    public static function linnworksUndoOutcomes(): iterable
    {
        yield 'undo worked' => [null, SkuChangeStatus::Undone];
        yield 'undo failed' => [new ExternalServiceUnavailableException('Linnworks', retryAfter: 5), SkuChangeStatus::UndoFailed];
    }

    #[Test]
    #[DataProvider('linnworksUndoOutcomes')]
    public function does_not_retry_after_a_shopwired_failure(?ExternalServiceUnavailableException $undoError, SkuChangeStatus $finalStatus): void
    {
        $this->mockUnreadableLinnworks();
        $this->mockLocalProduct();
        $this->mock(BasicProductUpdateClientInterface::class)
            ->expects('update')
            ->andThrow(new ResourceNotAvailableException('Shopwired', 'products/500', 'unknown', retryAfter: 30));
        $linnworks = $this->mock(InventoryUpdateClientInterface::class);
        $linnworks->expects('updateSku')->withArgs(static fn(Guid $item, Sku $to): bool => $to->value === 'NEW');
        $undo = $linnworks->expects('updateSku')->withArgs(static fn(Guid $item, Sku $to): bool => $to->value === 'OLD');
        if ($undoError !== null) {
            $undo->andThrow($undoError);
        }
        $statuses = $this->recordStatuses();

        $job = $this->runRenameJob();

        self::assertSame($finalStatus, \array_last($statuses->getArrayCopy()));
        $job->assertFailedWith(SkuUpdateFailedException::class);
        $job->assertNotReleased();
    }

    #[Test]
    public function does_not_retry_when_linnworks_cannot_be_read_back(): void
    {
        $this->mockUnreadableLinnworks();
        $this->mockLocalProduct();
        $this->mock(BasicProductUpdateClientInterface::class)->shouldNotReceive('update');
        $this->mock(InventoryUpdateClientInterface::class)
            ->expects('updateSku')
            ->andThrow(new ExternalServiceUnavailableException('Linnworks', retryAfter: 5));
        $this->recordStatuses();

        $job = $this->runRenameJob();

        $job->assertFailedWith(SkuUpdateFailedException::class);
        $job->assertNotReleased();
    }

    private function mockUnreadableLinnworks(): void
    {
        $linnworks = $this->mock(InventoryClientInterface::class);
        $linnworks->allows('resolveStockItemId')->andReturn(new Guid('550e8400-e29b-41d4-a716-446655440000'));
        $linnworks->allows('getStockItemFull')->andThrow(new ExternalServiceUnavailableException('Linnworks', retryAfter: 5));
    }

    private function mockLocalProduct(): void
    {
        Event::fake([ManagerAlertEvent::class]);
        $this->mock(ProductClientInterface::class);
        $this->mock(ProductRepositoryInterface::class)->allows('getBasicProduct')->andReturn(new ProductVariation(
            id: 501,
            productExternalId: 500,
            sku: 'OLD',
            priceOverride: null,
            costPrice: null,
            salePrice: null,
            stock: 0,
            weight: null,
            gtin: null,
            mpn: null,
            imageIndex: null,
        ));
    }

    /**
     * @return ArrayObject<int, SkuChangeStatus>
     */
    private function recordStatuses(): ArrayObject
    {
        /** @var ArrayObject<int, SkuChangeStatus> $statuses */
        $statuses = new ArrayObject();
        $audit = $this->mock(SkuChangeRepositoryInterface::class);
        $audit->allows('create')->andReturn('audit-id');
        $audit->allows('transition')->andReturnUsing(static function (string $id, SkuChangeStatus $from, SkuChangeStatus $to) use ($statuses): bool {
            $statuses[] = $to;

            return true;
        });

        return $statuses;
    }

    private function runRenameJob(): UpdateSkuJob
    {
        $job = new UpdateSkuJob(UpdateSkuCommand::provided('OLD', Sku::fromString('NEW'), SkuUpdateReason::Other))->withFakeQueueInteractions();
        new Pipeline(\app())
            ->send($job)
            ->through($job->middleware())
            ->then(static fn(UpdateSkuJob $job): mixed => \app()->call([$job, 'handle']));

        return $job;
    }

    #[Test]
    public function a_database_outage_before_the_rename_does_not_fail_the_job(): void
    {
        $this->mock(InventoryClientInterface::class);
        $this->mock(ProductClientInterface::class);
        $this->mock(BasicProductUpdateClientInterface::class);
        $this->mock(InventoryUpdateClientInterface::class);
        $this->mock(SkuChangeRepositoryInterface::class);
        $this->mock(ProductRepositoryInterface::class)->expects('getBasicProduct')->andThrow(new DatabaseUnavailableException(retryAfter: 30));

        $job = new UpdateSkuJob(UpdateSkuCommand::provided('OLD', Sku::fromString('NEW'), SkuUpdateReason::Other))->withFakeQueueInteractions();
        new Pipeline(\app())
            ->send($job)
            ->through($job->middleware())
            ->then(static fn(UpdateSkuJob $job): mixed => \app()->call([$job, 'handle']));

        $job->assertNotFailed();
        $job->assertReleased(30);
    }

    /**
     * Runs the job through its own middleware, as a worker does, recording that its body ran.
     *
     * @param (callable(): void)|null $whileRunning
     */
    private function runThroughMiddleware(UpdateSkuJob $job, ?callable $whileRunning = null): void
    {
        new Pipeline(\app())
            ->send($job)
            ->through($job->middleware())
            ->then(function (UpdateSkuJob $job) use ($whileRunning): void {
                $this->ran[] = $job->command->oldSku;

                if ($whileRunning !== null) {
                    $whileRunning();
                }
            });
    }
}
