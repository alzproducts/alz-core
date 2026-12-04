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

/**
 * bin/supabase-pair's status read and env resolution, in a fixture alz-core main checkout and worktree paired with a
 * fixture alz-admin worktree; `pnpm` answers the status JSON and `docker` the project labels on each published port.
 */
#[CoversNothing]
#[Group('repo-static')]
final class SupabasePairResolverTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/supabase-status';

    private const string OWN = WorktreeDbFixture::ADMIN_WORKTREE_ID;

    private WorktreeDbFixture $fixture;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->fixture = new WorktreeDbFixture();
        $this->fixture->admin();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->fixture->remove();

        parent::tearDown();
    }

    #[Test]
    public function a_paired_worktree_resolves_its_own_stack(): void
    {
        $this->fixture->pair();
        $this->fixture->stack(40021, 40022, self::OWN);

        $run = $this->pairScript($this->fixture->worktree, [], 'env', '--stack');

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $this->assertSame(
            "DB_CONNECTION=pgsql\nDB_HOST=127.0.0.1\nDB_PORT=40022\nDB_DATABASE=postgres\nDB_USERNAME=postgres\nDB_PASSWORD=postgres\n"
            . "DB_SSLMODE=disable\nDB_URL=\nSUPABASE_URL=http://127.0.0.1:40021\n",
            $run->getOutput(),
        );
    }

    #[Test]
    public function a_host_route_read_leaves_supabase_url_out(): void
    {
        $this->fixture->pair();
        $this->fixture->stack(40021, 40022, self::OWN);

        $run = $this->pairScript($this->fixture->worktree, [], 'env');

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $this->assertStringNotContainsString('SUPABASE_URL', $run->getOutput());
        $this->assertStringContainsString("DB_PORT=40022\n", $run->getOutput());
    }

    #[Test]
    public function the_main_checkout_resolves_alz_admins_main_stack_through_alz_admin(): void
    {
        $this->fixture->stack(54321, 54322, WorktreeDbFixture::ADMIN_COMMITTED_ID);

        $run = $this->pairScript($this->fixture->main, ['ALZ_ADMIN' => $this->fixture->adminMain()], 'env', '--stack');

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $lines = \explode("\n", \mb_rtrim($run->getOutput(), "\n"));
        $this->assertContains('SUPABASE_URL=http://127.0.0.1:54321', $lines);
        $this->assertContains('DB_PORT=54322', $lines);
        $this->assertSame([$this->fixture->adminMain() . ' | '], $this->fixture->calls('pnpm-env'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<int, list<string>>, string}>
     */
    public static function refusals(): iterable
    {
        $api = 'http://127.0.0.1:40021';
        $db = 'postgresql://postgres:postgres@127.0.0.1:40022/postgres';
        $own = [40021 => [self::OWN], 40022 => [self::OWN]];

        yield 'an API_URL port of 54321' => [
            ['API_URL' => 'http://127.0.0.1:54321', 'DB_URL' => $db], [54321 => [self::OWN], 40022 => [self::OWN]],
            "the paired stack's API_URL is on 54321, alz-admin's main stack port",
        ];
        yield 'a DB_URL port of 54322' => [
            ['API_URL' => $api, 'DB_URL' => 'postgresql://postgres:postgres@127.0.0.1:54322/postgres'], [40021 => [self::OWN], 54322 => [self::OWN]],
            "the paired stack's DB_URL is on 54322, alz-admin's main stack port",
        ];
        yield 'a project label equal to the committed project_id' => [
            ['API_URL' => $api, 'DB_URL' => $db], [40021 => [WorktreeDbFixture::ADMIN_COMMITTED_ID], 40022 => [WorktreeDbFixture::ADMIN_COMMITTED_ID]],
            "the paired stack's project label is the committed project_id " . WorktreeDbFixture::ADMIN_COMMITTED_ID,
        ];
        yield 'no project label' => [
            ['API_URL' => $api, 'DB_URL' => $db], [40021 => [''], 40022 => ['']],
            'a container publishing its ports has no com.supabase.cli.project label',
        ];
        yield 'two different project labels' => [
            ['API_URL' => $api, 'DB_URL' => $db], [40021 => ['alz-admin-wt-other'], 40022 => [self::OWN]],
            'its ports carry two project labels',
        ];
        yield 'no API_URL' => [['DB_URL' => $db], $own, 'its status has no API_URL'];
        yield 'no DB_URL' => [['API_URL' => $api], $own, 'its status has no DB_URL'];
        yield 'a label other than the worktree identity' => [
            ['API_URL' => $api, 'DB_URL' => $db], [40021 => ['alz-admin-wt-other'], 40022 => ['alz-admin-wt-other']],
            'its project label alz-admin-wt-other is not the expected identity ' . self::OWN,
        ];
        yield 'no container on the DB_URL port' => [['API_URL' => $api, 'DB_URL' => $db], [40021 => [self::OWN]], "no container publishes DB_URL's port 40022"];
        yield 'a non-loopback host' => [
            ['API_URL' => $api, 'DB_URL' => 'postgresql://postgres:postgres@10.0.0.7:40022/postgres'], $own,
            'host 10.0.0.7 is not 127.0.0.1 or localhost',
        ];
    }

    /**
     * @param array<string, mixed> $status
     * @param array<int, list<string>> $published
     */
    #[Test]
    #[DataProvider('refusals')]
    public function a_worktree_refuses_a_stack_it_cannot_prove_is_its_own(array $status, array $published, string $cause): void
    {
        $this->fixture->pair();
        $this->fixture->status((string) \json_encode($status));

        foreach ($published as $port => $labels) {
            $this->fixture->publish($port, ...$labels);
        }

        $run = $this->pairScript($this->fixture->worktree, [], 'env', '--stack');

        $this->assertSame(78, $run->getExitCode(), $run->getErrorOutput());
        $this->assertStringContainsString($cause, $run->getErrorOutput());
        $this->assertSame('', $run->getOutput());
    }

    /**
     * @param list<string> $args
     */
    #[Test]
    #[DataProvider('identityVerbs')]
    public function a_worktree_refuses_a_paired_checkout_without_its_own_identity(array $args): void
    {
        $this->fixture->pair();
        \file_put_contents($this->fixture->adminWorktree() . '/supabase/.env', "AUTH_HOOK_SECRET=own\n");
        $this->fixture->stack(40021, 40022, self::OWN);

        $run = $this->pairScript($this->fixture->worktree, [], ...$args);

        $this->assertSame(78, $run->getExitCode());
        $this->assertStringContainsString('supabase/.env sets no SUPABASE_PROJECT_ID', $run->getErrorOutput());
        $this->assertSame('', $run->getOutput());
    }

    /**
     * @param list<string> $args
     */
    #[Test]
    #[DataProvider('identityVerbs')]
    public function a_worktree_refuses_a_paired_checkout_whose_identity_is_the_main_stacks(array $args): void
    {
        $this->fixture->pair();
        \file_put_contents($this->fixture->adminWorktree() . '/supabase/.env', 'SUPABASE_PROJECT_ID=' . WorktreeDbFixture::ADMIN_COMMITTED_ID . "\n");
        $this->fixture->stack(40021, 40022, self::OWN);

        $run = $this->pairScript($this->fixture->worktree, [], ...$args);

        $this->assertSame(78, $run->getExitCode());
        $this->assertStringContainsString('supabase/.env names the committed project_id ' . WorktreeDbFixture::ADMIN_COMMITTED_ID . ", alz-admin's main stack identity", $run->getErrorOutput());
        $this->assertSame('', $run->getOutput());
        $this->assertSame([], $this->fixture->calls('tool-calls'));
    }

    #[Test]
    #[DataProvider('rootEnvFiles')]
    public function a_worktree_refuses_a_paired_checkout_whose_root_env_names_another_project(string $file): void
    {
        $this->fixture->pair();
        \file_put_contents($this->fixture->adminWorktree() . "/{$file}", "SUPABASE_PROJECT_ID=not-this-stack\n");
        $this->fixture->stack(40021, 40022, self::OWN);

        $run = $this->pairScript($this->fixture->worktree, [], 'env');

        $this->assertSame(78, $run->getExitCode());
        $this->assertStringContainsString("/{$file} sets SUPABASE_PROJECT_ID=not-this-stack, not the stack identity " . self::OWN, $run->getErrorOutput());
        $this->assertSame('', $run->getOutput());
    }

    #[Test]
    #[DataProvider('rootEnvFiles')]
    public function a_worktree_accepts_a_root_env_that_names_its_own_stack(string $file): void
    {
        $this->fixture->pair();
        \file_put_contents($this->fixture->adminWorktree() . "/{$file}", 'SUPABASE_PROJECT_ID=' . self::OWN . "\n");
        $this->fixture->stack(40021, 40022, self::OWN);

        $run = $this->pairScript($this->fixture->worktree, [], 'env');

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $this->assertStringContainsString('DB_PORT=40022', $run->getOutput());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function rootEnvFiles(): iterable
    {
        yield '.env' => ['.env'];
        yield '.env.local' => ['.env.local'];
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function identityVerbs(): iterable
    {
        yield 'env' => [['env']];
        yield 'status' => [['status']];
        yield 'run' => [['run', '--', 'echo', 'ran']];
        yield 'checkout' => [['checkout']];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function stoppedShapes(): iterable
    {
        yield 'a stopped container' => ['stopped-not-running.stderr'];
        yield 'a removed container, after supabase stop' => ['stopped-removed.stderr'];
    }

    #[Test]
    #[DataProvider('stoppedShapes')]
    public function either_stopped_shape_from_the_pinned_cli_reads_as_stopped(string $stderr): void
    {
        $this->fixture->pair();
        $this->fixture->status(null, (string) \file_get_contents(self::FIXTURES . "/{$stderr}"), 1);

        foreach (['status', 'env'] as $verb) {
            $run = $this->pairScript($this->fixture->worktree, [], $verb);

            $this->assertSame(69, $run->getExitCode(), "{$verb}: " . $run->getErrorOutput());
            $this->assertStringContainsString('is stopped; run make supabase-start', $run->getErrorOutput());
        }
    }

    #[Test]
    public function any_other_status_failure_leaves_the_stack_unresolved(): void
    {
        $this->fixture->pair();
        $this->fixture->status(null, "failed to read config: missing AUTH_HOOK_SECRET\n", 1);

        $run = $this->pairScript($this->fixture->worktree, [], 'status');

        $this->assertSame(78, $run->getExitCode());
        $this->assertStringContainsString('is unresolved: supabase status exited 1: failed to read config: missing AUTH_HOOK_SECRET', $run->getErrorOutput());
    }

    #[Test]
    public function the_status_read_runs_in_the_paired_checkout_with_the_callers_supabase_keys_cleared(): void
    {
        $this->fixture->pair();
        $this->fixture->stack(40021, 40022, self::OWN);

        $run = $this->pairScript(
            $this->fixture->worktree,
            ['SUPABASE_PROJECT_ID' => 'not-this-stack', 'SUPABASE_URL' => 'http://127.0.0.1:54321', 'AUTH_HOOK_SECRET' => 'not-this-stack'],
            'status',
        );

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $this->assertSame([$this->fixture->adminWorktree() . ' | '], $this->fixture->calls('pnpm-env'));
        $this->assertSame(['pnpm exec supabase status -o json'], $this->fixture->calls('tool-calls'));
    }

    #[Test]
    public function an_unpaired_worktree_never_falls_back_to_alz_admin(): void
    {
        $run = $this->pairScript($this->fixture->worktree, ['ALZ_ADMIN' => $this->fixture->adminMain()], 'status');

        $this->assertSame(78, $run->getExitCode());
        $this->assertStringContainsString('this worktree is not paired with an alz-admin worktree; run make pair', $run->getErrorOutput());
        $this->assertSame([], $this->fixture->calls('tool-calls'));
    }

    #[Test]
    public function the_main_checkout_without_alz_admin_refuses(): void
    {
        $run = $this->pairScript($this->fixture->main, [], 'checkout');

        $this->assertSame(78, $run->getExitCode());
        $this->assertStringContainsString('ALZ_ADMIN, which is not set', $run->getErrorOutput());
    }

    #[Test]
    public function a_stale_pair_naming_alz_admins_main_checkout_refuses_naming_unpair(): void
    {
        $this->fixture->pair($this->fixture->adminMain());

        $run = $this->pairScript($this->fixture->worktree, [], 'checkout');

        $this->assertSame(78, $run->getExitCode());
        $this->assertStringContainsString("is alz-admin's main checkout", $run->getErrorOutput());
        $this->assertStringContainsString('run make unpair', $run->getErrorOutput());
    }

    #[Test]
    public function a_git_failure_never_counts_as_the_main_checkout(): void
    {
        $dir = "{$this->fixture->root}/no-git";
        \mkdir("{$dir}/bin", 0o700, true);

        foreach (['worktree-db', 'supabase-pair'] as $script) {
            \symlink((string) \readlink("{$this->fixture->main}/bin/{$script}"), "{$dir}/bin/{$script}");
        }

        $run = $this->fixture->run($dir, ['ALZ_ADMIN' => $this->fixture->adminMain()], 'bin/supabase-pair', 'checkout');

        $this->assertSame(75, $run->getExitCode());
        $this->assertStringContainsString('git rev-parse failed', $run->getErrorOutput());
    }

    #[Test]
    public function a_first_pairing_refuses_while_the_worktrees_stack_is_up(): void
    {
        $this->stubStackStatus(0);

        $run = $this->pairScript($this->fixture->worktree, [], 'pair', $this->fixture->adminWorktree());

        $this->assertSame(78, $run->getExitCode());
        $this->assertStringContainsString('make stack-down', $run->getErrorOutput());
        $this->assertFileDoesNotExist("{$this->fixture->worktree}/tmp/alz-admin-pair");
    }

    #[Test]
    public function a_first_pairing_proceeds_while_the_worktrees_stack_is_down(): void
    {
        $this->stubStackStatus(1);

        $run = $this->pairScript($this->fixture->worktree, [], 'pair', $this->fixture->adminWorktree());

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $this->assertSame($this->fixture->adminWorktree(), \mb_trim((string) \file_get_contents("{$this->fixture->worktree}/tmp/alz-admin-pair")));
    }

    #[Test]
    public function a_first_pairing_refuses_when_the_stack_status_is_unknown(): void
    {
        $this->stubStackStatus(69);

        $run = $this->pairScript($this->fixture->worktree, [], 'pair', $this->fixture->adminWorktree());

        $this->assertSame(78, $run->getExitCode());
        $this->assertStringContainsString('exited 69', $run->getErrorOutput());
        $this->assertFileDoesNotExist("{$this->fixture->worktree}/tmp/alz-admin-pair");
    }

    /**
     * bin/supabase-pair reads `$BIN/stack status`; StackStubRun stubs the other direction, so the fixture worktree's own
     * bin/stack is replaced by one that exits with the given code.
     */
    private function stubStackStatus(int $code): void
    {
        $stack = "{$this->fixture->worktree}/bin/stack";
        \unlink($stack);
        \file_put_contents($stack, "#!/bin/sh\nexit {$code}\n");
        \chmod($stack, 0o755);
    }

    /**
     * @param array<string, string> $env
     */
    private function pairScript(string $cwd, array $env, string ...$arguments): Process
    {
        return $this->fixture->run($cwd, $env, 'bin/supabase-pair', ...$arguments);
    }
}
