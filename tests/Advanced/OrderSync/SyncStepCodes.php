<?php

declare(strict_types=1);

namespace Tests\Advanced\OrderSync;

use LogicException;
use Webmozart\Assert\Assert;

/**
 * Numbers every possible step, so that a generated step is one whole number.
 */
final readonly class SyncStepCodes
{
    private const array ORDER_CHOICES = [SourceOrders::REFERENCES, [SourceOrders::PAID], [SourceOrders::ON_ACCOUNT]];

    // intentional: a run makes at most 12 calls with 8 moments, so a higher number means an undisturbed run.
    private const int LAST_CALL = 14;

    private const int LAST_MOMENT = 16;

    private const int MOST_INTERRUPTING_STEPS = 3;

    /** @var non-empty-list<int> how many values each part of a step has, in the order step() takes them */
    private array $sizes;

    /**
     * @param list<StepAction>    $actions
     * @param list<WorkerFailure> $failures
     */
    public function __construct(
        private array $actions,
        private array $failures,
    ) {
        $orders = \count(self::ORDER_CHOICES);
        $this->sizes = [
            \count($actions), $orders, \count($failures), self::LAST_CALL + 1, $orders, self::LAST_MOMENT + 1, self::MOST_INTERRUPTING_STEPS,
        ];
    }

    public function highest(): int
    {
        return (int) \array_product($this->sizes) - 1;
    }

    /**
     * @param array<mixed> $codes as a property gets them, with no type
     *
     * @return list<SyncStep>
     */
    public function steps(array $codes): array
    {
        $steps = [];
        foreach ($codes as $code) {
            Assert::integer($code);
            $steps[] = $this->step($code);
        }

        return $steps;
    }

    /**
     * @return list<int> the codes of the same step with one part set to its first value
     */
    public function simpler(int $code): array
    {
        $codes = [];
        $unit = 1;
        foreach ($this->sizes as $size) {
            $part = \intdiv($code, $unit) % $size;
            if ($part > 0) {
                $codes[] = $code - $part * $unit;
            }
            $unit *= $size;
        }

        return $codes;
    }

    private function step(int $code): SyncStep
    {
        return new SyncStep(
            action: self::take($code, $this->actions),
            references: self::take($code, self::ORDER_CHOICES),
            failure: self::take($code, $this->failures),
            failsAtCall: self::take($code, \range(0, self::LAST_CALL)),
            affected: self::take($code, self::ORDER_CHOICES),
            interruptedAt: self::take($code, \range(0, self::LAST_MOMENT)),
            interruptedBy: self::take($code, \range(1, self::MOST_INTERRUPTING_STEPS)),
        );
    }

    /**
     * @template T
     *
     * @param int     $code    loses the part taken
     * @param list<T> $options
     *
     * @return T
     */
    private static function take(int &$code, array $options): mixed
    {
        $size = \count($options);
        $taken = $options[$code % $size] ?? throw new LogicException('A step code is not negative');
        $code = \intdiv($code, $size);

        return $taken;
    }
}
