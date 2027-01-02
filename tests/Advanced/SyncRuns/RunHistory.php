<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

use App\Application\QuickBooks\OrderSync\DTOs\OrderChunkRunDTO;
use Eris\Generator;
use Eris\Generator\GeneratedValue;
use Eris\Generator\GeneratedValueOptions;
use Eris\Generator\GeneratedValueSingle;
use Eris\Random\RandomRange;

/**
 * What happens to the sync runs in order, as numbers. Shrinks by dropping or simplifying one step at a time.
 *
 * @phpstan-type StepParts array{action: int, orders: int, job: int, attempts: int, chunkFate: int, orderFates: list<int>, stop: int, stoppedAt: int, interruptedAt: int}
 *
 * @implements Generator<list<StepParts>>
 */
final readonly class RunHistory implements Generator
{
    private const int MOST_STEPS = 16;

    /** One order, a full chunk, and runs of two and three chunks. */
    private const array RUN_SIZES = [1, 2, 20, 21, 41];

    private const int MOST_MORE_ORDERS = 3;

    private const int MOST_WAITING_JOBS = 4;

    private const int MOST_ORDER_FATES = 5;

    /** The most calls one worker makes: a catch-up of three chunks opens its run, adds two calls for each chunk and ends. */
    private const int MOST_CALLS = 9;

    private const array SIMPLEST = ['orders' => 0, 'job' => 0, 'attempts' => 1, 'chunkFate' => 0, 'orderFates' => [], 'stop' => 0, 'interruptedAt' => 0];

    /**
     * @return GeneratedValueSingle<list<StepParts>>
     */
    public function __invoke(mixed $size, RandomRange $rand): GeneratedValueSingle
    {
        $steps = [self::request($rand)];
        for ($left = $rand->rand(0, self::MOST_STEPS - 1); $left > 0; --$left) {
            $steps[] = $rand->rand(0, 3) === 0 ? self::request($rand) : self::job($rand);
        }

        return GeneratedValueSingle::fromJustValue($steps);
    }

    /**
     * @param GeneratedValue<mixed> $element
     *
     * @return GeneratedValueOptions<list<StepParts>>
     */
    public function shrink(GeneratedValue $element): GeneratedValueOptions
    {
        /** @var list<StepParts> $steps */
        $steps = $element->unbox();

        $shorter = [];
        $simpler = [];
        foreach ($steps as $place => $step) {
            $shorter[] = \array_values(\array_diff_key($steps, [$place => true]));
            foreach (self::simplerSteps($step) as $option) {
                $simpler[] = \array_values(\array_replace($steps, [$place => $option]));
            }
        }

        return new GeneratedValueOptions(\array_map(
            static fn(array $option): GeneratedValueSingle => GeneratedValueSingle::fromJustValue($option),
            [...$shorter, ...$simpler],
        ));
    }

    /**
     * @return StepParts
     */
    private static function request(RandomRange $rand): array
    {
        $size = self::RUN_SIZES[$rand->rand(0, \count(self::RUN_SIZES) - 1)] ?? 1;

        return [
            ...self::SIMPLEST,
            ...self::disturbance($rand),
            'action' => $rand->rand(RunAction::RequestOrders->value, RunAction::CatchUp->value),
            'orders' => $size,
        ];
    }

    /**
     * @return StepParts
     */
    private static function job(RandomRange $rand): array
    {
        $fates = [];
        for ($left = $rand->rand(0, self::MOST_ORDER_FATES); $left > 0; --$left) {
            $fates[] = $rand->rand(0, \count(OrderFate::cases()) - 1);
        }

        return [
            ...self::disturbance($rand),
            'action' => RunAction::RunJob->value,
            'orders' => $rand->rand(0, self::MOST_MORE_ORDERS),
            'job' => $rand->rand(0, self::MOST_WAITING_JOBS - 1),
            // intentional: random steps alone would seldom take one chunk to its last attempt.
            'attempts' => $rand->rand(0, 4) === 0 ? OrderChunkRunDTO::MAX_ATTEMPTS : 1,
            'chunkFate' => $rand->rand(0, \count(ChunkFate::cases()) - 1),
            'orderFates' => $fates,
        ];
    }

    /**
     * @return array{stop: int, stoppedAt: int, interruptedAt: int}
     */
    private static function disturbance(RandomRange $rand): array
    {
        return [
            // intentional: two workers in three are not stopped, so that most histories keep a run with exact counts.
            'stop' => \max(0, $rand->rand(-5, \count(CallStop::cases()) - 1)),
            'stoppedAt' => $rand->rand(1, self::MOST_CALLS),
            'interruptedAt' => \max(0, $rand->rand(-self::MOST_CALLS, self::MOST_CALLS)),
        ];
    }

    /**
     * @param StepParts $step
     *
     * @return list<StepParts>
     */
    private static function simplerSteps(array $step): array
    {
        $simplest = [...self::SIMPLEST, 'orders' => $step['action'] === RunAction::RunJob->value ? 0 : 1];
        $options = [];
        foreach ($simplest as $part => $value) {
            $option = [...$step, $part => $value];
            if ($option !== $step) {
                /** @var StepParts $option */
                $options[] = $option;
            }
        }

        return $options;
    }
}
