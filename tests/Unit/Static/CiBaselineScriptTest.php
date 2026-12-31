<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

#[CoversNothing]
#[Group('repo-static')]
final class CiBaselineScriptTest extends TestCase
{
    private const string SCRIPT = __DIR__ . '/../../../bin/ci-baseline';

    private const string DOCKER = <<<'SH'
        #!/bin/sh
        case " $* " in
            *" $STUB_FAIL "*) echo "stub failed at $STUB_FAIL"; exit 3 ;;
            *" port "*) echo 127.0.0.1:5000 ;;
        esac
        SH;

    private string $root;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->root = \sys_get_temp_dir() . '/ci-baseline-' . \bin2hex(\random_bytes(6));
        \mkdir("{$this->root}/bin", 0o700, true);
        \file_put_contents("{$this->root}/bin/docker", self::DOCKER);
        \chmod("{$this->root}/bin/docker", 0o755);
    }

    #[Override]
    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->root]))->mustRun();

        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function bootStages(): iterable
    {
        yield 'pull' => ['pull'];
        yield 'Postgres' => ['up'];
        yield 'Auth migrations' => ['auth-migrate'];
        yield 'Realtime migrations' => ['realtime-migrate'];
    }

    #[Test]
    #[DataProvider('bootStages')]
    public function a_failed_baseline_start_fails_the_wait(string $stage): void
    {
        $this->assertSame(0, $this->baseline('start', $stage)->getExitCode());

        $wait = $this->baseline('wait');

        $this->assertSame(3, $wait->getExitCode());
        $this->assertStringContainsString("stub failed at {$stage}", $wait->getOutput());
        $this->assertFileDoesNotExist("{$this->root}/github-env");
    }

    #[Test]
    public function a_boot_that_died_without_an_exit_code_fails_the_wait(): void
    {
        $dead = new Process(['true']);
        $dead->start();
        $pid = (string) $dead->getPid();
        $dead->wait();
        \mkdir("{$this->root}/baseline");
        \file_put_contents("{$this->root}/baseline/pid", $pid);
        \file_put_contents("{$this->root}/baseline/log", '');

        $this->assertSame(1, $this->baseline('wait')->getExitCode());
    }

    #[Test]
    public function wait_publishes_the_port_of_a_booted_baseline(): void
    {
        $this->assertSame(0, $this->baseline('start')->getExitCode());

        $wait = $this->baseline('wait');

        $this->assertSame(0, $wait->getExitCode(), $wait->getErrorOutput());
        $this->assertStringEqualsFile("{$this->root}/github-env", "DB_PORT=5000\n");
    }

    private function baseline(string $verb, string $failingStage = 'none'): Process
    {
        $process = new Process([self::SCRIPT, $verb], null, [
            'PATH' => "{$this->root}/bin:" . \getenv('PATH'),
            'RUNNER_TEMP' => $this->root,
            'GITHUB_ENV' => "{$this->root}/github-env",
            'BASELINE_DB_PASSWORD' => 'x',
            'STUB_FAIL' => $failingStage,
        ]);
        $process->run();

        return $process;
    }
}
