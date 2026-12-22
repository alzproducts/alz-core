<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Tests\Unit\Static\Support\GitHooksInstalledCheck;

#[CoversNothing]
#[Group('repo-static')]
final class PrewarmScriptTest extends TestCase
{
    private const string SCRIPT = __DIR__ . '/../../../bin/prewarm';

    private const string COMPOSER_CACHE = __DIR__ . '/../../../.agents/skills/verify/cloud-composer-cache';

    private const string LOGGER = <<<'SH'
        #!/bin/sh
        echo "$(basename "$0") $*" >>"$PREWARM_TEST_CALLS"
        [ "$(basename "$0") $1" != "docker info" ] || [ ! -f "$PREWARM_TEST_CALLS.no-daemon" ]
        SH;

    private string $root;

    private string $repo;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->root = (string) \realpath((string) \tempnam(\sys_get_temp_dir(), 'prewarm-'));
        \unlink($this->root);
        $this->repo = "{$this->root}/repo";
        \mkdir("{$this->repo}/bin", 0o777, true);
        \mkdir("{$this->root}/stubs");
        \copy(self::SCRIPT, "{$this->repo}/bin/prewarm");
        \chmod("{$this->repo}/bin/prewarm", 0o755);
        \mkdir("{$this->repo}/.agents/skills/verify", 0o777, true);
        \copy(self::COMPOSER_CACHE, "{$this->repo}/.agents/skills/verify/cloud-composer-cache");
        \chmod("{$this->repo}/.agents/skills/verify/cloud-composer-cache", 0o755);
        \file_put_contents("{$this->repo}/Dockerfile", "FROM scratch\n");
        \file_put_contents("{$this->repo}/Dockerfile.verify", "ARG RUNTIME_IMAGE\nFROM scratch AS vendor\n" . 'FROM ${RUNTIME_IMAGE}' . "\n");

        foreach (['docker', 'ensure'] as $stub) {
            \file_put_contents("{$this->root}/stubs/{$stub}", self::LOGGER);
            \chmod("{$this->root}/stubs/{$stub}", 0o755);
        }

        $this->git('init', '-q');
        $this->git('add', '-A');
        $this->git('-c', 'user.name=t', '-c', 'user.email=t@example.invalid', '-c', 'core.hooksPath=/dev/null', '-c', 'commit.gpgsign=false', 'commit', '-q', '-m', 'fixture');
    }

    #[Override]
    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->root]))->run();

        parent::tearDown();
    }

    #[Test]
    public function prewarm_runs_the_ensure_step_before_the_verify_image_build(): void
    {
        $run = $this->prewarm();

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $calls = $this->calls();
        $this->assertSame("ensure {$this->repo}", $calls[0]);
        $this->assertSame('docker info', $calls[1]);
        $this->assertMatchesRegularExpression('#^docker build --progress plain -t alz-core-prewarm-runtime:latest /\S+$#', $calls[2]);
        $this->assertMatchesRegularExpression('#^docker build --progress plain -f /\S+/Dockerfile\.verify --build-arg RUNTIME_IMAGE=alz-core-prewarm-runtime:latest --target vendor /\S+$#', $calls[3]);
        $this->assertCount(4, $calls);
    }

    #[Test]
    public function prewarm_exits_0_with_stdin_closed(): void
    {
        $run = $this->prewarm();

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $this->assertStringEndsWith("prewarm: done\n", $run->getOutput());
    }

    #[Test]
    public function prewarm_exits_0_without_a_docker_daemon_or_an_ensure_step(): void
    {
        \touch("{$this->root}/calls.no-daemon");
        \unlink("{$this->root}/stubs/ensure");

        $run = $this->prewarm();

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $this->assertStringContainsString('no ensure step at', $run->getOutput());
        $this->assertStringEndsWith("prewarm: no Docker daemon; nothing to build\n", $run->getOutput());
        $this->assertSame(['docker info'], $this->calls());
    }

    private function prewarm(): Process
    {
        $process = new Process(['sh', '-c', 'exec "$0" </dev/null', "{$this->repo}/bin/prewarm"], $this->root, [
            'PATH' => "{$this->root}/stubs:" . \getenv('PATH'),
            'PREWARM_ENSURE' => "{$this->root}/stubs/ensure",
            'PREWARM_TEST_CALLS' => "{$this->root}/calls",
            ...GitHooksInstalledCheck::cleanGitEnv(),
        ]);
        $process->setTimeout(60);
        $process->run();

        return $process;
    }

    /** @return list<string> */
    private function calls(): array
    {
        $calls = (string) @\file_get_contents("{$this->root}/calls");

        return $calls === '' ? [] : \explode("\n", \mb_rtrim($calls, "\n"));
    }

    private function git(string ...$arguments): void
    {
        (new Process(['git', ...$arguments], $this->repo, GitHooksInstalledCheck::cleanGitEnv()))->mustRun();
    }
}
