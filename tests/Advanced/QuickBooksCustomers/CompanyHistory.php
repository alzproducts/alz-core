<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksCustomers;

use Closure;

/**
 * One company through staff changes and syncs of the same few names, with a rule checked after each sync. Each step is
 * decoded from one whole number, so that a failing history shrinks one number at a time: 0 does nothing, the next
 * numbers change the company by hand, and the highest run a sync.
 */
final readonly class CompanyHistory
{
    public const int NAMES = 4;

    /** Add a customer or a supplier, in any of three casings, or make the customer inactive. */
    private const int CHANGES = 7;

    /** intentional: each change has many numbers, or nearly every step would be a sync. */
    private const int CHANGE_STEPS = self::NAMES * self::CHANGES * 75;

    /** For each name: not asked for, asked for in one of two casings, or asked for in both. */
    private const int ASKS = 4;

    private const int ASKED_LISTS = self::ASKS ** self::NAMES;

    private const int FAULTS = 5;

    private const int CALLS = 4;

    public const int LAST_STEP = self::CHANGE_STEPS + self::ASKED_LISTS * self::FAULTS * self::CALLS;

    /**
     * @param list<string> $names
     * @param Closure(SyncRun, QuickBooksCompany): void $afterEachSync given the company as the sync left it
     */
    public function __construct(
        private CustomerSync $sync,
        private QuickBooksCompany $company,
        private array $names,
        private Closure $afterEachSync,
    ) {}

    /**
     * @param list<int> $steps
     */
    public function play(array $steps): void
    {
        foreach ($steps as $step) {
            if ($step > self::CHANGE_STEPS) {
                $this->playSync($step - self::CHANGE_STEPS - 1);
            } elseif ($step > 0) {
                $this->playChange($step - 1);
            }
        }
    }

    /**
     * @param list<string> $names
     */
    public function sync(array $names, PlannedFault $plannedFault): SyncRun
    {
        $run = $this->sync->run($this->company, \array_map(static fn(string $name) => CodedDraft::of($name), $names), $plannedFault);
        ($this->afterEachSync)($run, $this->company);

        return $run;
    }

    private function playChange(int $code): void
    {
        $name = $this->names[$code % self::NAMES] ?? '';
        $change = \intdiv($code, self::NAMES) % self::CHANGES;

        if ($change === self::CHANGES - 1) {
            $this->company->deactivate($name);

            return;
        }

        $this->company->add(
            Casing::from(\intdiv($change, 2))->of($name),
            $change % 2 === 0 ? HolderKind::ActiveCustomer : HolderKind::Supplier,
        );
    }

    private function playSync(int $code): void
    {
        $faultCode = \intdiv($code, self::ASKED_LISTS);

        $this->sync(
            $this->askedNames($code % self::ASKED_LISTS),
            new PlannedFault(CallFault::from($faultCode % self::FAULTS), \intdiv($faultCode, self::FAULTS)),
        );
    }

    /**
     * @return list<string>
     */
    private function askedNames(int $code): array
    {
        $asked = [];
        foreach ($this->names as $index => $name) {
            $asked[] = match (\intdiv($code, self::ASKS ** $index) % self::ASKS) {
                0 => [],
                1 => [$name],
                2 => [Casing::Upper->of($name)],
                default => [Casing::Lower->of($name), $name],
            };
        }

        return \array_merge(...$asked);
    }
}
