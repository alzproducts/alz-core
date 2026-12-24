<?php

declare(strict_types=1);

namespace Tests\Advanced\SkuRename;

use App\Application\Inventory\Enums\SkuChangeStatus;
use App\Application\Inventory\UseCases\AlertStuckSkuChangesUseCase;
use App\Application\Inventory\UseCases\UpdateSkuUseCase;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\TransientApiFailure;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Inventory\Commands\UpdateSkuCommand;
use App\Domain\Inventory\Enums\SkuUpdateReason;
use App\Domain\Notifications\Events\ManagerAlertEvent;
use App\Infrastructure\Jobs\Inventory\UpdateSkuJob;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use Closure;
use Illuminate\Events\Dispatcher;
use Illuminate\Queue\Jobs\FakeJob;
use Webmozart\Assert\Assert;

/**
 * One rename taken through every delivery of its job, then through the stuck-change check until that check finishes.
 */
final class SkuRenameHistory
{
    public const string OLD_SKU = 'OLD-SKU';

    public const string NEW_SKU = 'NEW-SKU';

    private const string UNRELATED_SKU = 'UNRELATED-SKU';

    private const int MOST_DELIVERIES = 3;

    public readonly InMemoryLinnworks $linnworks;

    public readonly InMemoryShopwired $shopwired;

    public readonly InMemorySkuChanges $changes;

    public readonly Dispatcher $events;

    /** @var list<RenameDelivery> */
    private array $deliveries = [];

    /** @var list<string> */
    private array $alertedChangeIds = [];

    public function __construct(private readonly FaultScript $faults, bool $renamesVariation, bool $newSkuIsTaken)
    {
        $otherSku = $newSkuIsTaken ? self::NEW_SKU : self::UNRELATED_SKU;
        $this->linnworks = new InMemoryLinnworks($faults, self::OLD_SKU, $otherSku);
        $this->shopwired = new InMemoryShopwired($faults, self::OLD_SKU, $otherSku, $renamesVariation);
        $this->changes = new InMemorySkuChanges($faults);
        $this->events = new Dispatcher();
        $this->events->listen(ManagerAlertEvent::class, function (ManagerAlertEvent $alert): void {
            $this->faults->duringAlert(function () use ($alert): void {
                $changeId = $alert->context['sku_change_id'] ?? null;
                Assert::string($changeId);
                $this->alertedChangeIds[] = $changeId;
            });
        });
    }

    public function play(UpdateSkuUseCase $rename, AlertStuckSkuChangesUseCase $stuckCheck): void
    {
        do {
            $isDeliveredAgain = $this->deliver($rename);
        } while ($isDeliveredAgain && \count($this->deliveries) < self::MOST_DELIVERIES);

        do {
            $isFinished = self::finishes($stuckCheck->execute(...));
        } while (! $isFinished);
    }

    /**
     * @return list<RenameDelivery>
     */
    public function deliveries(): array
    {
        return $this->deliveries;
    }

    /**
     * @return list<RenameDelivery> the deliveries whose change ended with one of these statuses
     */
    public function deliveriesEndedAs(SkuChangeStatus ...$wanted): array
    {
        $statuses = $this->changes->statuses();

        return \array_values(\array_filter(
            $this->deliveries,
            static fn(RenameDelivery $delivery): bool => \in_array($statuses[$delivery->changeId ?? ''] ?? null, $wanted, true),
        ));
    }

    /**
     * @return list<string>
     */
    public function alertedChangeIds(): array
    {
        return $this->alertedChangeIds;
    }

    public function describe(): string
    {
        return $this->faults->describe();
    }

    /**
     * @return bool whether the queue delivers the job again
     */
    private function deliver(UpdateSkuUseCase $rename): bool
    {
        $before = $this->skus();
        $changesBefore = $this->changes->statuses();
        $shopwiredCallsBefore = $this->shopwired->renameCalls();
        $faultsBefore = $this->faults->faultsMet();
        $workerDied = false;
        $isRetried = false;
        $alertFailed = false;

        try {
            $isRetried = self::jobAsksForRetry($rename);
        } catch (WorkerDiedError) {
            $workerDied = true;
        } catch (AlertNotQueuedException) {
            // intentional: the queue tries a job again after any exception the job lets out.
            $isRetried = true;
            $alertFailed = true;
        }

        $this->deliveries[] = new RenameDelivery(
            changeId: \array_key_first(\array_diff_key($this->changes->statuses(), $changesBefore)),
            before: $before,
            after: $this->skus(),
            calledShopwired: $this->shopwired->renameCalls() > $shopwiredCallsBefore,
            isRetried: $isRetried,
            alertFailed: $alertFailed,
            metNoFault: $this->faults->faultsMet() === $faultsBefore,
        );

        return $workerDied || $isRetried;
    }

    private static function jobAsksForRetry(UpdateSkuUseCase $rename): bool
    {
        $queueJob = new FakeJob();
        $job = new UpdateSkuJob(UpdateSkuCommand::provided(self::OLD_SKU, Sku::fromTrusted(self::NEW_SKU), SkuUpdateReason::MergeProducts));
        $job->setJob($queueJob);

        try {
            new HandleApiExceptions()->handle($job, static function () use ($job, $rename): void {
                $job->handle($rename);
            });
        } catch (TransientApiFailure) {
            return true;
        }

        return $queueJob->isReleased();
    }

    /**
     * @param Closure(): void $stuckCheck
     */
    private static function finishes(Closure $stuckCheck): bool
    {
        try {
            $stuckCheck();
        } catch (WorkerDiedError|AlertNotQueuedException|DatabaseOperationFailedException|ExternalServiceUnavailableException) {
            return false;
        }

        return true;
    }

    private function skus(): SkuPair
    {
        return new SkuPair($this->linnworks->sku(), $this->shopwired->sku());
    }
}
