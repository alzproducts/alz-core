<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\GitHooks;

use App\DevTools\GitHooks\PHPStanPrePushHook;
use Igorsgm\GitHooks\Exceptions\HookFailException;
use Igorsgm\GitHooks\Git\Log;
use Illuminate\Console\Command;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use ReflectionMethod;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use Tests\Unit\Static\Support\GitHooksInstalledCheck;

// intentional: grouped because it drives git and the Makefile, and the verify test image ships no Makefile.
#[CoversClass(PHPStanPrePushHook::class)]
#[Group('repo-static')]
final class PHPStanPrePushHookTest extends TestCase
{
    private string $sandbox = '';

    private string $previousDirectory = '';

    /** @var array<string, string> */
    private array $inheritedGitEnv = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->sandbox = \sys_get_temp_dir() . '/phpstan-hook-' . \bin2hex(\random_bytes(6));
        \mkdir($this->sandbox . '/bin', 0o700, true);
        $this->previousDirectory = (string) \getcwd();
        \chdir($this->sandbox);
        $this->hideInheritedGitEnv();

        $root = \dirname(__DIR__, 4);
        \copy($root . '/Makefile', $this->sandbox . '/Makefile');
        \copy($root . '/bin/worktree-db', $this->sandbox . '/bin/worktree-db');
        \chmod($this->sandbox . '/bin/worktree-db', 0o755);

        $this->git('init', '--quiet', '--initial-branch=feature');
        $this->git('config', 'user.email', 'test@example.invalid');
        $this->git('config', 'user.name', 'Test');
        $this->git('config', 'commit.gpgsign', 'false');
        $this->git('remote', 'add', 'origin', $this->sandbox . '/origin.git');
        $this->write('.git/info/exclude', "/bin/\n/Makefile\n/vendor/\n/phpstan-args\n");
        $this->commitFile('README.md', "base\n");
        $this->git('update-ref', 'refs/remotes/origin/develop', 'HEAD');
        $this->git('symbolic-ref', 'refs/remotes/origin/HEAD', 'refs/remotes/origin/develop');
        $this->stubPhpstan(exitCode: 0);
    }

    #[Override]
    protected function tearDown(): void
    {
        foreach ($this->inheritedGitEnv as $name => $value) {
            \putenv("{$name}={$value}");
            $_SERVER[$name] = $value;
        }
        \chdir($this->previousDirectory);
        (new Process(['rm', '-rf', $this->sandbox]))->mustRun();

        parent::tearDown();
    }

    public function test_it_runs_make_analyse_with_a_600_second_timeout(): void
    {
        $hook = new PHPStanPrePushHook();

        self::assertSame(['make', 'analyse'], new ReflectionMethod($hook, 'getProcessCommand')->invoke($hook));
        self::assertSame(600, new ReflectionMethod($hook, 'getTimeout')->invoke($hook));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function triggerFiles(): iterable
    {
        foreach (['composer.json', 'composer.lock', 'phpstan.neon', 'phpstan-complexity-baseline.neon', 'phpstan-custom-rules.neon'] as $file) {
            yield $file => [$file];
        }
    }

    #[DataProvider('triggerFiles')]
    public function test_a_changed_trigger_file_runs_the_full_analysis(string $file): void
    {
        $this->commitFile($file, "changed\n");
        // intentional: a later commit, so a check of the last commit alone would miss the change.
        $this->commitFile('README.md', "changed\n");

        $result = $this->runHook($this->command());

        self::assertSame('next', $result);
        self::assertStringEqualsFile($this->sandbox . '/phpstan-args', 'analyse');
    }

    public function test_it_runs_when_only_an_exception_changes(): void
    {
        $this->commitFile('phpstan/exceptions/planted.neon', "changed\n");

        $result = $this->runHook($this->command());

        self::assertSame('next', $result);
        self::assertStringEqualsFile($this->sandbox . '/phpstan-args', 'analyse');
    }

    public function test_no_changed_trigger_file_passes_without_starting_phpstan(): void
    {
        // intentional: a trigger file that moved only on trunk is outside the branch's range.
        $this->git('checkout', '--quiet', '-b', 'trunk');
        $this->commitFile('composer.lock', "trunk\n");
        $this->git('update-ref', 'refs/remotes/origin/develop', 'HEAD');
        $this->git('checkout', '--quiet', 'feature');
        $this->commitFile('README.md', "changed\n");

        $result = $this->runHook($this->command());

        self::assertSame('next', $result);
        self::assertFileDoesNotExist($this->sandbox . '/phpstan-args');
    }

    public function test_a_failing_analysis_fails_the_push(): void
    {
        $this->commitFile('composer.lock', "changed\n");
        $this->stubPhpstan(exitCode: 1);

        $this->expectException(HookFailException::class);
        $this->expectExceptionMessage('PHPStan failed.');

        $this->runHook($this->command());
    }

    public function test_a_missing_origin_head_fails_the_push_and_names_the_fix(): void
    {
        $this->git('remote', 'set-head', 'origin', '--delete');
        $command = $this->command();

        try {
            $this->runHook($command);
            self::fail('The hook did not fail.');
        } catch (HookFailException) {
            $command->shouldHaveReceived('error')->with(Mockery::pattern('/git remote set-head origin --auto/'))->once();
            self::assertFileDoesNotExist($this->sandbox . '/phpstan-args');
        }
    }

    private function command(): Command&MockInterface
    {
        return Mockery::spy(Command::class);
    }

    private function runHook(Command $command): mixed
    {
        $hook = new PHPStanPrePushHook();
        $hook->setCommand($command);

        return $hook->handle(new Log(''), static fn(): string => 'next');
    }

    // intentional: git exports these to a running hook, and they would point the hook's own git call at this repository.
    private function hideInheritedGitEnv(): void
    {
        foreach (\array_keys(GitHooksInstalledCheck::cleanGitEnv()) as $name) {
            $value = \getenv($name);
            if ($value !== false) {
                $this->inheritedGitEnv[$name] = $value;
            }
            \putenv($name);
            unset($_SERVER[$name], $_ENV[$name]);
        }
    }

    private function stubPhpstan(int $exitCode): void
    {
        $this->write('vendor/bin/phpstan', <<<PHP
            <?php
            file_put_contents(dirname(__DIR__, 2) . '/phpstan-args', implode(' ', array_slice(\$argv, 1)));
            exit({$exitCode});
            PHP);
    }

    private function write(string $path, string $contents): void
    {
        $file = $this->sandbox . '/' . $path;
        if (! \is_dir(\dirname($file))) {
            \mkdir(\dirname($file), 0o700, true);
        }
        \file_put_contents($file, $contents);
    }

    private function commitFile(string $path, string $contents): void
    {
        $this->write($path, $contents);
        $this->git('add', '--all');
        $this->git('commit', '--quiet', '-m', $path);
    }

    private function git(string ...$args): void
    {
        (new Process(['git', ...$args], $this->sandbox))->mustRun();
    }
}
