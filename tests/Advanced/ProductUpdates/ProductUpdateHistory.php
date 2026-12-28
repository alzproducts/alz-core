<?php

declare(strict_types=1);

namespace Tests\Advanced\ProductUpdates;

use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Domain\Catalog\Product\ValueObjects\FilterValueChange;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Jobs\Catalog\UpdateProductFilterJob;
use Closure;
use Illuminate\Container\Container;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Webmozart\Assert\Assert;

/**
 * Plays the steps of one product. A failed update is tried again after the step that follows it. A filter job that finds
 * another at work on the product runs again as soon as that one ends.
 *
 * @phpstan-import-type FilterChange from ShopProduct
 * @phpstan-import-type FieldChanges from ShopProduct
 * @phpstan-import-type Step from ProductUpdateSteps
 */
final class ProductUpdateHistory
{
    /** @var list<UpdateAttempt> */
    public private(set) array $filterAttempts = [];

    /** @var list<array{UpdateAttempt, int}> each with the slot it cleared */
    public private(set) array $savedSlotClears = [];

    /** @var list<array{UpdateAttempt, FieldChanges}> each with the changes it asked for */
    public private(set) array $fieldAttempts = [];

    /** @var list<array{UpdateAttempt, FieldChanges}> */
    public private(set) array $savedFieldAttempts = [];

    /** @var list<UpdateAttempt> each a filter update with the filter job that started during it */
    public private(set) array $overlaps = [];

    public function __construct(
        private readonly InMemoryShopwired $shopwired,
        private readonly ProductUpdateClientInterface $client,
    ) {}

    /**
     * @param list<Step> $steps
     */
    public function play(array $steps): void
    {
        while ($steps !== []) {
            $step = \array_shift($steps);
            $fault = UpdateFault::tryFrom(\array_shift($step['faults']) ?? '');
            $this->take($step, $fault);

            if ($fault !== null) {
                \array_splice($steps, 1, 0, [$step]);
            }
        }
    }

    /**
     * @param Step $step
     */
    private function take(array $step, ?UpdateFault $fault): void
    {
        $change = $step['change'];

        if ($step['byStaff']) {
            $this->shopwired->editByStaff(isset($change['filter'])
                ? $this->shopwired->product->withFilterChange($change['filter'])
                : $this->shopwired->product->withFieldChanges($change['fields']));
        } elseif (isset($change['filter'])) {
            $this->updateFilter($change['filter'], $step['overlap'], $fault);
        } else {
            $this->updateFields($change['fields'], $fault);
        }
    }

    /**
     * @param FieldChanges $changes
     */
    private function updateFields(array $changes, ?UpdateFault $fault): void
    {
        $before = $this->shopwired->product;
        $this->shopwired->prepareForUpdate($fault);
        self::meeting($fault, fn() => $this->client->updateCustomFields(InMemoryShopwired::PRODUCT_ID, $changes));
        $expected = self::isSaved($fault) ? $before->withFieldChanges($changes) : $before;
        $attempt = new UpdateAttempt($before, $expected, $this->shopwired->product);
        $this->fieldAttempts[] = [$attempt, $changes];

        if (self::isSaved($fault)) {
            $this->savedFieldAttempts[] = [$attempt, $changes];
        }
    }

    /**
     * @param FilterChange $change
     * @param FilterChange|null $overlap
     */
    private function updateFilter(array $change, ?array $overlap, ?UpdateFault $fault): void
    {
        $before = $this->shopwired->product;
        $expected = self::isSaved($fault) ? $before->withFilterChange($change) : $before;
        $overlapping = $overlap === null ? null : self::job($overlap);
        $this->shopwired->prepareForUpdate($fault, $overlapping === null ? null : fn() => $this->work($overlapping));
        self::meeting($fault, fn() => $this->work(self::job($change)));
        $attempt = new UpdateAttempt($before, $expected, $this->shopwired->product);
        $this->filterAttempts[] = $attempt;

        if (self::isSaved($fault) && $change['kind'] === FilterChangeKind::ClearSlot->value) {
            $this->savedSlotClears[] = [$attempt, $change['slot']];
        }

        if ($overlap !== null) {
            $this->shopwired->prepareForUpdate(null);
            if ($overlapping->job === null || $overlapping->job->isReleased()) {
                $this->work($overlapping);
            }
            $this->overlaps[] = new UpdateAttempt($before, $expected->withFilterChange($overlap), $this->shopwired->product);
        }
    }

    /**
     * Only the job's own rule against overlapping is run: its other middleware needs Redis and changes no write.
     */
    private function work(UpdateProductFilterJob $job): void
    {
        $job->withFakeQueueInteractions();

        new Pipeline(Container::getInstance())
            ->send($job)
            ->through(\array_filter($job->middleware(), static fn(object $middleware): bool => $middleware instanceof WithoutOverlapping))
            ->then(fn(UpdateProductFilterJob $job) => $job->handle($this->client));
    }

    /**
     * @param FilterChange $change
     */
    private static function job(array $change): UpdateProductFilterJob
    {
        return new UpdateProductFilterJob(IntId::from(InMemoryShopwired::PRODUCT_ID), $change['slot'], match (FilterChangeKind::from($change['kind'])) {
            FilterChangeKind::ReplaceSlot => $change['values'],
            FilterChangeKind::ClearSlot => null,
            FilterChangeKind::AddValue => FilterValueChange::add($change['values'][0]),
            FilterChangeKind::RemoveValue => FilterValueChange::remove($change['values'][0]),
        });
    }

    private static function isSaved(?UpdateFault $fault): bool
    {
        return $fault === null || $fault->savesTheChange();
    }

    /**
     * @param Closure(): void $update
     */
    private static function meeting(?UpdateFault $fault, Closure $update): void
    {
        try {
            $update();
            Assert::null($fault, 'An update that failed was reported as done.');
        } catch (AbstractApiException $failure) {
            if ($fault === null) {
                throw $failure;
            }
        }
    }
}
