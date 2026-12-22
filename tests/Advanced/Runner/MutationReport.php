<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

/**
 * The figures of one Pest mutation run, read from its printed output.
 */
final readonly class MutationReport
{
    /** What bin/mutation-canary-check prints once the canary, a mutation run of its own, has passed. */
    private const string CANARY_PASSED = 'mutation canary ok:';

    /**
     * @param list<string> $survivors one line per mutant no test caught
     */
    private function __construct(
        public int $mutants,
        public float $score,
        public array $survivors,
        public string $belowMinimum,
    ) {}

    /**
     * @return self|null null when the output holds no finished run after a passed canary
     */
    public static function fromOutput(string $output): ?self
    {
        $plain = (string) \preg_replace('/\e\[[0-9;]*[A-Za-z]/', '', $output);
        $run = \mb_strstr($plain, self::CANARY_PASSED);

        if ($run === false
            || \preg_match('/^ *Mutations: +(.+)$/m', $run, $counts) !== 1
            || \preg_match('/^ *Score: +([\d.]+)%/m', $run, $score) !== 1) {
            return null;
        }

        return new self(
            \array_sum(\array_map(\intval(...), \explode(',', $counts[1]))),
            (float) $score[1],
            self::survivorsIn($run),
            \preg_match('/Mutation score below expected:.*$/m', $run, $below) === 1 ? \mb_trim($below[0]) : '',
        );
    }

    /**
     * @return list<string>
     */
    private static function survivorsIn(string $run): array
    {
        \preg_match_all('/^ *(UNTESTED|UNCOVERED) +(\S+) +> (Line \d+: \w+)/m', $run, $rows, PREG_SET_ORDER);

        return \array_map(static fn(array $row): string => "{$row[2]} {$row[3]} (" . \mb_strtolower($row[1]) . ')', $rows);
    }
}
