<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

/**
 * Runs property test files in a PHPUnit process of their own and reads back what each property left.
 */
final readonly class PropertyProcess
{
    private const string FINISHED_REPORT = 'junit.xml';

    private const string CONFIGURATION = 'phpunit-advanced.xml';

    public function __construct(
        private LimitedCommand $command,
        private string $runDirectory,
    ) {}

    /**
     * @param string|null $test one property, as PropertyResult names it
     */
    public function run(PropertySuite $suite, int $seed, int $cases, ?string $test = null): PropertyProcessResult
    {
        // intentional: a directory of its own per process, so no result of an earlier run is read as this one's.
        $results = $this->runDirectory . '/properties/' . $suite->id . '-' . \bin2hex(\random_bytes(4));
        \mkdir($results, 0o777, true);

        $exitCode = $this->command->run(
            [
                PHP_BINARY, 'vendor/bin/phpunit', '--configuration', self::CONFIGURATION, '--no-coverage', '--do-not-cache-result', '--colors=never',
                // intentional: PHPUnit fills this report only when it ends normally, so an empty one shows a process that died.
                '--log-junit', $results . '/' . self::FINISHED_REPORT,
                ...($test === null ? [] : ['--filter', '/(^|\\\\)' . \preg_quote($test, '/') . '$/']),
                ...$suite->files,
            ],
            [
                AbstractPropertyTestCase::RESULTS_VARIABLE => $results,
                AbstractPropertyTestCase::CASES_VARIABLE => (string) $cases,
                AbstractPropertyTestCase::SEED_VARIABLE => (string) $seed,
            ],
            $this->runDirectory . '/' . $suite->id . '.log',
        );

        return new PropertyProcessResult($exitCode, self::hasContent($results . '/' . self::FINISHED_REPORT), PropertyResult::readAll($results));
    }

    private static function hasContent(string $file): bool
    {
        return \is_file($file) && \file_get_contents($file) !== '';
    }
}
