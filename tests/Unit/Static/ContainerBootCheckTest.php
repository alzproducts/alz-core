<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

// intentional: grouped although it reads no git. The verify test image ships no bin/.
#[CoversNothing]
#[Group('repo-static')]
final class ContainerBootCheckTest extends TestCase
{
    private const string SCRIPT = __DIR__ . '/../../../bin/check-container-boot';

    private const string URL = 'http://127.0.0.1:8000/up';

    private const string DOCKER = <<<'SH'
        #!/bin/sh
        case "$1" in
            inspect) echo "$STUB_RUNNING" ;;
            logs) echo "container log line" ;;
        esac
        SH;

    private const string CURL = <<<'SH'
        #!/bin/sh
        echo "$*" >>"$STUB_CURL_CALLS"
        if [ "$(wc -l <"$STUB_CURL_CALLS")" -gt "$STUB_FAILED_ANSWERS" ]; then printf 200; else printf 503; exit 22; fi
        SH;

    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = \sys_get_temp_dir() . '/container-boot-' . \bin2hex(\random_bytes(6));
        \mkdir($this->directory);
        foreach (['docker' => self::DOCKER, 'curl' => self::CURL] as $name => $stub) {
            \file_put_contents("{$this->directory}/{$name}", $stub);
            \chmod("{$this->directory}/{$name}", 0o755);
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        \array_map(\unlink(...), \glob($this->directory . '/*') ?: []);
        \rmdir($this->directory);

        parent::tearDown();
    }

    #[Test]
    public function boot_check_passes_once_up_returns_200(): void
    {
        $check = $this->check(running: true, failedAnswers: 1, limit: 60);

        self::assertSame(0, $check->getExitCode(), $check->getErrorOutput());
        self::assertStringContainsString(self::URL . ' returned 200', $check->getOutput());
    }

    #[Test]
    public function boot_check_fails_when_the_container_exits_before_serving(): void
    {
        $check = $this->check(running: false, failedAnswers: \PHP_INT_MAX, limit: 60);

        self::assertSame(1, $check->getExitCode(), $check->getOutput());
        self::assertStringContainsString('web exited before serving', $check->getErrorOutput());
        self::assertStringContainsString('container log line', $check->getErrorOutput());
    }

    #[Test]
    public function boot_check_fails_when_up_never_answers(): void
    {
        $check = $this->check(running: true, failedAnswers: \PHP_INT_MAX, limit: 1);

        self::assertSame(1, $check->getExitCode(), $check->getOutput());
        self::assertStringContainsString('did not return 200 within 1s (last status: 503)', $check->getErrorOutput());
        self::assertStringContainsString('container log line', $check->getErrorOutput());
    }

    private function check(bool $running, int $failedAnswers, int $limit): Process
    {
        $process = new Process([self::SCRIPT, 'web', self::URL, (string) $limit], null, [
            'PATH' => "{$this->directory}:" . \getenv('PATH'),
            'STUB_RUNNING' => $running ? 'true' : 'false',
            'STUB_CURL_CALLS' => "{$this->directory}/curl-calls",
            'STUB_FAILED_ANSWERS' => (string) $failedAnswers,
        ]);
        $process->run();

        return $process;
    }
}
