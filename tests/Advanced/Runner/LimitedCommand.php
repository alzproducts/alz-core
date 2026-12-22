<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

use App\DevTools\GitHooks\ProcessTreeProcess;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Runs one command at low CPU priority, on at most {@see RunLimits::WORKERS} cores, with every PHP process under it
 * held to {@see RunLimits::MEMORY_PER_PROCESS}, and kills its whole process tree at the deadline.
 */
final readonly class LimitedCommand
{
    private const int SIGNAL_EXIT_BASE = 128;

    public function __construct(
        private string $root,
        private Deadline $deadline,
    ) {}

    /**
     * @param non-empty-list<string> $command
     * @param array<string, string> $environment
     *
     * @return int|null the exit code; null when the time cap cut it
     */
    public function run(array $command, array $environment, string $logFile): ?int
    {
        $seconds = $this->deadline->remainingSeconds();
        if ($seconds <= 0.0) {
            return null;
        }

        $process = new ProcessTreeProcess(
            [...self::priority(), ...self::cores(), ...$command],
            $this->root,
            [...$environment, 'PHP_INI_SCAN_DIR' => self::memoryLimitScanPath(\dirname($logFile))],
            timeout: $seconds,
        );
        $process->disableOutput();

        try {
            return $process->run(static function (string $stream, string $output) use ($logFile): void {
                \file_put_contents($logFile, $output, FILE_APPEND);
            });
        } catch (ProcessTimedOutException) {
            return null;
        } catch (ProcessSignaledException $killed) {
            return self::SIGNAL_EXIT_BASE + $killed->getSignal();
        }
    }

    /**
     * @return array{string, string, string}
     */
    private static function priority(): array
    {
        return ['nice', '-n', (string) RunLimits::NICENESS];
    }

    /**
     * intentional: the CPU affinity, not a worker-count option. Pest counts the cores it may use, and passing the option breaks every mutant run (Makefile, MUTATE_FLAGS).
     *
     * @return list<string> empty where taskset does not exist, as on macOS
     */
    private static function cores(): array
    {
        $taskset = new ExecutableFinder()->find('taskset');

        return $taskset === null ? [] : [$taskset, '--cpu-list', '0-' . (RunLimits::WORKERS - 1)];
    }

    /**
     * intentional: an ini directory, not a -d flag, which the PHP processes that Pest starts would not inherit.
     */
    private static function memoryLimitScanPath(string $runDirectory): string
    {
        $directory = $runDirectory . '/php-ini';
        if (! \is_dir($directory) && ! \mkdir($directory, 0o777, true)) {
            throw new RuntimeException("Cannot create {$directory}");
        }
        \file_put_contents($directory . '/memory.ini', 'memory_limit=' . RunLimits::MEMORY_PER_PROCESS . "\n");

        // intentional: an empty first part keeps PHP's own ini directory.
        return (string) \getenv('PHP_INI_SCAN_DIR') . PATH_SEPARATOR . $directory;
    }
}
