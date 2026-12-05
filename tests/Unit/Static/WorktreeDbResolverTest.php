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
use Tests\Unit\Static\Support\WorktreeDbFixture;

#[CoversNothing]
#[Group('repo-static')]
final class WorktreeDbResolverTest extends TestCase
{
    private const string NO_DB = 'no database for this worktree: run make db-up (or make serve)';

    private const string PAIRED_CONNECTION = 'host=127.0.0.1 port=40022 user=postgres password=postgres url=';

    private WorktreeDbFixture $fixture;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->fixture = new WorktreeDbFixture();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->fixture->remove();

        parent::tearDown();
    }

    #[Test]
    public function is_worktree_tells_a_linked_worktree_from_the_main_checkout(): void
    {
        $worktree = $this->resolve($this->fixture->worktree, [], '--is-worktree');
        $main = $this->resolve($this->fixture->main, [], '--is-worktree');

        $this->assertSame([0, "1\n"], [$worktree->getExitCode(), $worktree->getOutput()]);
        $this->assertSame([0, "0\n"], [$main->getExitCode(), $main->getOutput()]);
        $this->assertSame([], $this->fixture->calls('docker-calls'), 'the worktree test asks git alone');
    }

    #[Test]
    public function a_worktree_command_gets_the_worktree_postgres(): void
    {
        $this->fixture->dbUp();

        $run = $this->resolve($this->fixture->worktree, [], 'php', 'artisan', 'migrate');

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $this->assertSame([WorktreeDbFixture::OWN_CONNECTION], $this->fixture->connections());
        $this->assertSame(['artisan migrate | ' . WorktreeDbFixture::OWN_CONNECTION], $this->fixture->calls('php-calls'));
    }

    #[Test]
    public function a_worktree_without_its_postgres_refuses_before_running_anything(): void
    {
        $run = $this->resolve($this->fixture->worktree, [], 'php', 'artisan', 'migrate');

        $this->assertSame(75, $run->getExitCode());
        $this->assertSame('bin/worktree-db: ' . self::NO_DB . "\n", $run->getErrorOutput());
        $this->assertSame([], $this->fixture->calls('php-calls'));
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function passThroughs(): iterable
    {
        yield 'a caller DB_HOST' => [['DB_HOST' => '10.0.0.7'], 'host=10.0.0.7 port=54322 user=postgres password=postgres url='];
        yield 'a caller DB_PORT' => [['DB_PORT' => '6543'], 'host=127.0.0.1 port=6543 user=postgres password=postgres url='];
        yield 'a caller DB_URL' => [['DB_URL' => 'postgres://u:p@10.0.0.7:6543/db'], 'host=127.0.0.1 port=54322 user=postgres password=postgres url=postgres://u:p@10.0.0.7:6543/db'];
        yield 'a blank caller DB_URL' => [['DB_URL' => ''], WorktreeDbFixture::MAIN_CONNECTION];
        yield 'CI=true' => [['CI' => 'true'], WorktreeDbFixture::MAIN_CONNECTION];
    }

    /**
     * @param array<string, string> $env
     */
    #[Test]
    #[DataProvider('passThroughs')]
    public function a_caller_connection_ci_or_container_run_passes_through_unchanged(array $env, string $connection): void
    {
        $run = $this->resolve($this->fixture->worktree, $env, 'php', 'artisan', 'migrate');

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $this->assertSame([$connection], $this->fixture->connections());
        $this->assertSame([], $this->fixture->calls('docker-calls'), 'a pass-through never asks the stack');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function containerImages(): iterable
    {
        yield 'offline dev image' => ['Dockerfile.dev'];
        yield 'local stack image' => ['Dockerfile.local'];
    }

    #[Test]
    #[DataProvider('containerImages')]
    public function every_image_that_runs_make_marks_itself_a_container(string $dockerfile): void
    {
        $contents = \file_get_contents(\dirname(__DIR__, 3) . '/' . $dockerfile);

        $this->assertIsString($contents);
        $this->assertMatchesRegularExpression('/^ENV ALZ_CONTAINER=1$/m', $contents);
    }

    #[Test]
    public function a_container_run_passes_through_unchanged_without_git(): void
    {
        $dir = "{$this->fixture->root}/no-git";
        \mkdir("{$dir}/bin", 0o700, true);
        \symlink((string) \readlink("{$this->fixture->main}/bin/worktree-db"), "{$dir}/bin/worktree-db");

        $run = $this->fixture->run($dir, ['ALZ_CONTAINER' => '1'], 'bin/worktree-db', 'php', 'vendor/bin/pest');

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $this->assertSame(['vendor/bin/pest | host= port= user= password= url='], $this->fixture->calls('php-calls'));
    }

    #[Test]
    public function the_main_checkout_keeps_its_env(): void
    {
        $this->fixture->dbUp();

        $run = $this->resolve($this->fixture->main, [], 'php', 'artisan', 'migrate');

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $this->assertSame([WorktreeDbFixture::MAIN_CONNECTION], $this->fixture->connections());
        $this->assertSame([], $this->fixture->calls('docker-calls'));
    }

    #[Test]
    public function a_git_failure_refuses(): void
    {
        $dir = "{$this->fixture->root}/no-git";
        \mkdir("{$dir}/bin", 0o700, true);
        \symlink((string) \readlink("{$this->fixture->main}/bin/worktree-db"), "{$dir}/bin/worktree-db");

        foreach ([['php', 'artisan', 'migrate'], ['--is-worktree']] as $arguments) {
            $run = $this->fixture->run($dir, [], 'bin/worktree-db', ...$arguments);

            $this->assertSame(75, $run->getExitCode(), \implode(' ', $arguments));
            $this->assertStringContainsString('git rev-parse failed', $run->getErrorOutput());
        }

        $this->assertSame([], $this->fixture->calls('php-calls'));
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function usages(): iterable
    {
        yield 'no command' => [[]];
        yield 'only --destructive' => [['--destructive']];
        yield '--is-worktree with a command' => [['--is-worktree', 'php']];
    }

    /**
     * @param list<string> $arguments
     */
    #[Test]
    #[DataProvider('usages')]
    public function it_refuses_a_bad_usage(array $arguments): void
    {
        $run = $this->resolve($this->fixture->worktree, [], ...$arguments);

        $this->assertSame(64, $run->getExitCode());
        $this->assertStringContainsString('usage: bin/worktree-db', $run->getErrorOutput());
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function destructiveRefusals(): iterable
    {
        yield 'a caller DB_HOST with the .env 54322' => [['DB_HOST' => '127.0.0.1'], "its database port '54322' is not this worktree's Postgres"];
        yield 'a caller non-loopback DB_HOST' => [['DB_HOST' => '10.0.0.7', 'DB_PORT' => (string) WorktreeDbFixture::PORT], "its database host '10.0.0.7' is not loopback"];
        yield 'a portless DB_URL' => [['DB_URL' => 'postgres://postgres:postgres@127.0.0.1/postgres'], "its database port '5432' is not this worktree's Postgres"];
        yield 'a DB_URL on 54322' => [['DB_URL' => 'postgres://postgres:postgres@localhost:54322/postgres', 'DB_PORT' => (string) WorktreeDbFixture::PORT], "its database port '54322' is not this worktree's Postgres"];
        yield 'CI=true with the .env 54322' => [['CI' => 'true'], "its database port '54322' is not this worktree's Postgres"];
        $own = WorktreeDbFixture::PORT;
        $query = 'DB_URL sets its host or port in the query string';
        yield 'a DB_URL whose query sets the port' => [['DB_URL' => "postgres://postgres:postgres@127.0.0.1:{$own}/postgres?sslmode=disable&port=54322"], $query];
        yield 'a DB_URL whose query sets the host' => [['DB_URL' => "postgres://postgres:postgres@127.0.0.1:{$own}/postgres?host=10.0.0.7"], $query];
    }

    /**
     * @param array<string, string> $env
     */
    #[Test]
    #[DataProvider('destructiveRefusals')]
    public function a_destructive_run_refuses_any_connection_but_the_worktree_postgres(array $env, string $reason): void
    {
        $this->fixture->dbUp();

        $run = $this->resolve($this->fixture->worktree, $env, '--destructive', 'php', 'artisan', 'dev:seed-fake');

        $this->assertSame(75, $run->getExitCode());
        $this->assertStringContainsString("refusing a destructive run: {$reason}", $run->getErrorOutput());
        $this->assertSame([], $this->fixture->calls('php-calls'));
    }

    #[Test]
    public function a_destructive_container_run_in_a_worktree_still_refuses_the_env_database(): void
    {
        $this->fixture->dbUp();

        $run = $this->resolve($this->fixture->worktree, ['ALZ_CONTAINER' => '1'], '--destructive', 'php', 'artisan', 'dev:seed-fake');

        $this->assertSame(75, $run->getExitCode());
        $this->assertStringContainsString("its database port '54322' is not this worktree's Postgres", $run->getErrorOutput());
        $this->assertSame([], $this->fixture->calls('php-calls'));
    }

    #[Test]
    public function a_destructive_run_without_the_worktree_postgres_refuses(): void
    {
        $run = $this->resolve($this->fixture->worktree, ['DB_HOST' => '127.0.0.1', 'DB_PORT' => (string) WorktreeDbFixture::PORT], '--destructive', 'php', 'artisan', 'dev:seed-fake');

        $this->assertSame(75, $run->getExitCode());
        $this->assertSame('bin/worktree-db: refusing a destructive run: ' . self::NO_DB . "\n", $run->getErrorOutput());
        $this->assertSame([], $this->fixture->calls('php-calls'));
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function destructiveRuns(): iterable
    {
        $own = (string) WorktreeDbFixture::PORT;

        yield 'no caller keys' => [[], WorktreeDbFixture::OWN_CONNECTION];
        yield 'the caller names the worktree postgres' => [['DB_HOST' => 'localhost', 'DB_PORT' => $own], "host=localhost port={$own} user=postgres password=postgres url="];
        yield 'a DB_URL on the worktree port' => [['DB_URL' => "postgres://postgres:x@127.0.0.1:{$own}/postgres"], "host=127.0.0.1 port=54322 user=postgres password=postgres url=postgres://postgres:x@127.0.0.1:{$own}/postgres"];
        yield 'a DB_URL on the worktree port with a harmless query' => [
            ['DB_URL' => "postgres://postgres:x@127.0.0.1:{$own}/postgres?sslmode=disable"],
            "host=127.0.0.1 port=54322 user=postgres password=postgres url=postgres://postgres:x@127.0.0.1:{$own}/postgres?sslmode=disable",
        ];
    }

    /**
     * @param array<string, string> $env
     */
    #[Test]
    #[DataProvider('destructiveRuns')]
    public function a_destructive_run_on_the_worktree_postgres_runs(array $env, string $connection): void
    {
        $this->fixture->dbUp();

        $run = $this->resolve($this->fixture->worktree, $env, '--destructive', 'php', 'artisan', 'dev:seed-fake');

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $this->assertSame([$connection], $this->fixture->connections());
    }

    #[Test]
    public function a_destructive_run_in_the_main_checkout_keeps_its_env(): void
    {
        $run = $this->resolve($this->fixture->main, [], '--destructive', 'php', 'artisan', 'dev:seed-fake');

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $this->assertSame([WorktreeDbFixture::MAIN_CONNECTION], $this->fixture->connections());
    }

    #[Test]
    public function a_paired_worktree_command_gets_the_paired_stack_and_never_the_compose_postgres(): void
    {
        $this->paired();

        $run = $this->resolve($this->fixture->worktree, [], 'php', 'artisan', 'migrate');

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $this->assertSame([self::PAIRED_CONNECTION], $this->fixture->connections());
        $this->assertSame([], \preg_grep('/ port pgsql /', $this->fixture->calls('docker-calls')), 'bin/stack db-env is never asked');
    }

    #[Test]
    public function a_paired_worktree_passes_the_resolver_refusal_through_with_its_own_code(): void
    {
        $this->fixture->admin();
        $this->fixture->pair();
        $this->fixture->status(null, (string) \file_get_contents(\dirname(__DIR__, 2) . '/Fixtures/supabase-status/stopped-removed.stderr'), 1);

        foreach ([[], ['--destructive']] as $flags) {
            $run = $this->resolve($this->fixture->worktree, [], ...[...$flags, 'php', 'artisan', 'migrate']);

            $this->assertSame(69, $run->getExitCode(), $run->getErrorOutput());
            $this->assertStringContainsString('is stopped; run make supabase-start', $run->getErrorOutput());
            $this->assertStringNotContainsString('make db-up', $run->getErrorOutput());
        }

        $this->assertSame([], $this->fixture->calls('php-calls'));
    }

    #[Test]
    public function a_paired_destructive_run_refuses_a_connection_off_the_paired_port(): void
    {
        $this->paired();

        $run = $this->resolve($this->fixture->worktree, ['DB_HOST' => '127.0.0.1'], '--destructive', 'php', 'artisan', 'dev:seed-fake');

        $this->assertSame(75, $run->getExitCode());
        $this->assertStringContainsString(
            "refusing a destructive run: its database port '54322' is not the paired stack's database (40022); unset DB_URL, DB_HOST and DB_PORT, so the paired stack is used",
            $run->getErrorOutput(),
        );
        $this->assertSame([], $this->fixture->calls('php-calls'));
    }

    #[Test]
    public function a_paired_destructive_run_on_the_paired_stack_runs(): void
    {
        $this->paired();

        $run = $this->resolve($this->fixture->worktree, [], '--destructive', 'php', 'artisan', 'dev:seed-fake');

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $this->assertSame([self::PAIRED_CONNECTION], $this->fixture->connections());
    }

    private function paired(): void
    {
        $this->fixture->admin();
        $this->fixture->pair();
        $this->fixture->stack(40021, 40022, WorktreeDbFixture::ADMIN_WORKTREE_ID);
    }

    /**
     * @param array<string, string> $env
     */
    private function resolve(string $cwd, array $env, string ...$arguments): Process
    {
        return $this->fixture->run($cwd, $env, 'bin/worktree-db', ...$arguments);
    }
}
