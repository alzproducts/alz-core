<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

// intentional: grouped although it reads no git. The verify test image ships no bin/.
#[CoversNothing]
#[Group('repo-static')]
final class TestWorkerMemoryScriptTest extends TestCase
{
    private const int MIB = 1048576;

    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = \sys_get_temp_dir() . '/test-worker-memory-' . \bin2hex(\random_bytes(6));
        \mkdir($this->directory);
        $this->writeWorker(101, '1', 250);
        $this->writeWorker(202, '2', 320);
    }

    #[Override]
    protected function tearDown(): void
    {
        \array_map(\unlink(...), \glob($this->directory . '/*') ?: []);
        \rmdir($this->directory);

        parent::tearDown();
    }

    public function test_it_fails_when_a_worker_peak_exceeds_the_limit(): void
    {
        $run = $this->runScript('--peak-limit=300M');

        self::assertSame(1, $run->getExitCode(), $run->getOutput());
        self::assertStringContainsString('worker 2 (pid 202) peaked at 320.0M, over the 300.0M peak limit', $run->getErrorOutput());
        self::assertStringNotContainsString('pid 101', $run->getErrorOutput());
    }

    public function test_it_passes_when_every_worker_peak_is_within_the_limit(): void
    {
        $run = $this->runScript('--peak-limit=320M');

        self::assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        self::assertStringContainsString('highest peak: 320.0M', $run->getOutput());
    }

    public function test_it_passes_without_a_peak_limit(): void
    {
        self::assertSame(0, $this->runScript()->getExitCode());
    }

    private function runScript(string ...$options): Process
    {
        $process = new Process(['php', \dirname(__DIR__, 3) . '/bin/test-worker-memory', ...$options, $this->directory]);
        $process->run();

        return $process;
    }

    private function writeWorker(int $pid, string $token, int $peakMib): void
    {
        $peak = $peakMib * self::MIB;
        $lines = [
            ['event' => 'start', 'usage' => 40 * self::MIB, 'peak' => 40 * self::MIB],
            ['event' => 'file', 'file' => "/repo/tests/Unit/Worker{$pid}Test.php", 'usage' => $peak, 'peak' => $peak],
            ['event' => 'worker', 'files' => 1, 'peak' => $peak, 'limit' => '512M'],
        ];
        $json = \array_map(static fn(array $line): string => \json_encode($line + ['token' => $token, 'pid' => $pid], \JSON_THROW_ON_ERROR), $lines);

        \file_put_contents("{$this->directory}/worker-{$pid}.jsonl", \implode("\n", $json) . "\n");
    }
}
