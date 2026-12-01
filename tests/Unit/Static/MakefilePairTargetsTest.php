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
 * The pair targets and the Supabase targets of a paired worktree: real `make` in a fixture alz-core worktree and a fixture
 * alz-admin worktree, with stub `pnpm` answering the paired status and stub `docker` the project labels.
 */
#[CoversNothing]
#[Group('repo-static')]
final class MakefilePairTargetsTest extends TestCase
{
    private const string OWN = WorktreeDbFixture::ADMIN_WORKTREE_ID;

    private const string PAIRED_CONNECTION = 'host=127.0.0.1 port=40022 user=postgres password=postgres url=';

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
    public function make_pair_writes_the_canonical_alz_admin_worktree_path(): void
    {
        $make = $this->pair($this->fixture->root . '/./admin-wt');

        $this->assertSame(0, $make->getExitCode(), $make->getErrorOutput());
        $this->assertSame($this->fixture->adminWorktree() . "\n", $this->pairFile());
        $this->assertStringContainsString('paired with ' . $this->fixture->adminWorktree(), $make->getOutput());
    }

    #[Test]
    public function make_pair_without_with_names_its_usage(): void
    {
        $make = $this->fixture->make($this->fixture->worktree, [], 'pair');

        $this->assertNotSame(0, $make->getExitCode());
        $this->assertStringContainsString('usage: make pair WITH=<alz-admin worktree>', $make->getErrorOutput());
        $this->assertNull($this->pairFile());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pairRefusals(): iterable
    {
        yield 'not an alz-admin checkout' => ['home', 'is not an alz-admin checkout'];
        yield "alz-admin's main checkout" => ['admin', "is alz-admin's main checkout"];
        yield 'claimed by another alz-core checkout' => ['admin-wt', 'is already paired with the alz-core checkout'];
        yield 'this worktree already paired' => ['admin-wt', 'this worktree is already paired with'];
    }

    #[Test]
    #[DataProvider('pairRefusals')]
    public function make_pair_refuses_and_leaves_the_pair_file_as_it_was(string $target, string $cause): void
    {
        if ($cause === 'is already paired with the alz-core checkout') {
            \mkdir("{$this->fixture->main}/tmp", 0o700, true);
            \file_put_contents("{$this->fixture->main}/tmp/alz-admin-pair", $this->fixture->adminWorktree() . "\n");
        }

        $before = null;

        if ($cause === 'this worktree is already paired with') {
            $before = "{$this->fixture->root}/elsewhere\n";
            \file_put_contents("{$this->fixture->worktree}/tmp/alz-admin-pair", $before);
        }

        $make = $this->pair("{$this->fixture->root}/{$target}");

        $this->assertMakeError(78, 'pair', $make);
        $this->assertStringContainsString($cause, $make->getErrorOutput());
        $this->assertSame($before, $this->pairFile());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function startAndReset(): iterable
    {
        yield 'supabase-start' => ['supabase-start'];
        yield 'supabase-reset' => ['supabase-reset'];
    }

    #[Test]
    #[DataProvider('startAndReset')]
    public function an_unpaired_worktree_refuses_to_start_or_reset_naming_make_pair(string $target): void
    {
        $this->fixture->stack(54321, 54322, WorktreeDbFixture::ADMIN_COMMITTED_ID);

        $make = $this->fixture->make($this->fixture->worktree, [], $target);

        $this->assertMakeError(78, $target, $make);
        $this->assertStringContainsString('run make pair', $make->getErrorOutput());
        $this->assertSame([], $this->fixture->calls('tool-calls'), 'no pnpm call, so nothing started');
        $this->assertSame([], $this->composeCalls());
    }

    #[Test]
    public function a_running_paired_stack_is_checked_and_left_alone(): void
    {
        $this->fixture->pair();
        $this->fixture->stack(40021, 40022, self::OWN);

        $make = $this->fixture->make($this->fixture->worktree, [], 'supabase-start');

        $this->assertSame(0, $make->getExitCode(), $make->getErrorOutput());
        $this->assertStringContainsString('Supabase already running', $make->getOutput());
        $this->assertSame(['pnpm exec supabase status -o json', 'pnpm exec supabase status -o json'], $this->fixture->calls('tool-calls'));
        $this->assertSame([], $this->fixture->calls('php-calls'));
    }

    #[Test]
    public function a_running_stack_that_is_not_the_paired_identity_refuses_before_anything_runs(): void
    {
        $this->fixture->pair();
        $this->fixture->stack(40021, 40022, 'alz-admin-wt-other');

        $make = $this->fixture->make($this->fixture->worktree, [], 'supabase-start');

        $this->assertNotSame(0, $make->getExitCode());
        $this->assertStringContainsString('is not the expected identity ' . self::OWN, $make->getErrorOutput());
        $this->assertSame([], \preg_grep('/^pnpm (supabase:start|db:setup-local)/', $this->fixture->calls('tool-calls')));
    }

    #[Test]
    public function a_stopped_paired_stack_is_started_then_reset_and_seeded(): void
    {
        $this->fixture->pair();
        $this->fixture->stoppedUntilStart(40021, 40022, self::OWN);

        $make = $this->fixture->make($this->fixture->worktree, [], 'supabase-start');

        $this->assertSame(0, $make->getExitCode(), $make->getOutput() . $make->getErrorOutput());
        $this->assertSame(
            ['pnpm exec supabase status -o json', 'pnpm supabase:start', 'pnpm exec supabase status -o json', 'pnpm exec supabase status -o json', 'pnpm db:setup-local', 'pnpm exec supabase status -o json'],
            $this->fixture->calls('tool-calls'),
        );
        $this->assertSame(
            ['artisan dev:seed-fake --dry-run | ' . self::PAIRED_CONNECTION, 'artisan dev:seed-fake | ' . self::PAIRED_CONNECTION],
            $this->fixture->calls('php-calls'),
        );
        $this->assertStringContainsString('recreate ok', $make->getOutput());
    }

    #[Test]
    public function an_unresolved_paired_status_starts_and_resets_nothing(): void
    {
        $this->fixture->pair();
        $this->fixture->status(null, "failed to read config: missing AUTH_HOOK_SECRET\n", 1);

        $make = $this->fixture->make($this->fixture->worktree, [], 'supabase-start');

        $this->assertMakeError(78, 'supabase-start', $make);
        $this->assertStringContainsString('is unresolved', $make->getErrorOutput());
        $this->assertSame(['pnpm exec supabase status -o json'], $this->fixture->calls('tool-calls'));
        $this->assertSame([], $this->fixture->calls('php-calls'));
    }

    #[Test]
    public function supabase_reset_resets_the_paired_checkout_with_the_callers_supabase_keys_cleared(): void
    {
        $this->fixture->pair();
        $this->fixture->stack(40021, 40022, self::OWN);

        $make = $this->fixture->make($this->fixture->worktree, ['SUPABASE_PROJECT_ID' => 'not-this-stack', 'AUTH_HOOK_SECRET' => 'not-this-stack'], 'supabase-reset');

        $this->assertSame(0, $make->getExitCode(), $make->getErrorOutput());
        $this->assertSame(['pnpm exec supabase status -o json', 'pnpm db:setup-local'], $this->fixture->calls('tool-calls'));
        $admin = $this->fixture->adminWorktree();
        $this->assertSame(["{$admin} | ", "{$admin} | ", "ALZ_CORE_PATH={$this->fixture->worktree}"], $this->fixture->calls('pnpm-env'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pairedRuns(): iterable
    {
        yield 'supabase-stop' => ['supabase-stop', 'pnpm exec supabase stop'];
        yield 'supabase-status' => ['supabase-status', 'pnpm exec supabase status -o json'];
    }

    #[Test]
    #[DataProvider('pairedRuns')]
    public function a_paired_supabase_target_runs_in_the_paired_checkout_with_the_callers_supabase_keys_cleared(string $target, string $call): void
    {
        $this->fixture->pair();
        $this->fixture->stack(40021, 40022, self::OWN);

        $make = $this->fixture->make($this->fixture->worktree, ['SUPABASE_PROJECT_ID' => 'not-this-stack', 'AUTH_HOOK_SECRET' => 'not-this-stack'], $target);

        $this->assertSame(0, $make->getExitCode(), $make->getErrorOutput());
        $this->assertSame($call, \array_slice($this->fixture->calls('tool-calls'), -1)[0] ?? null);
        $this->assertSame([], \array_values(\array_diff($this->fixture->calls('pnpm-env'), [$this->fixture->adminWorktree() . ' | '])));
    }

    #[Test]
    public function supabase_seed_users_seeds_the_paired_stack_with_its_own_coordinates_not_the_callers(): void
    {
        $this->fixture->pair();
        $this->fixture->stack(40021, 40022, self::OWN);

        $make = $this->fixture->make($this->fixture->worktree, ['SUPABASE_URL' => 'http://127.0.0.1:54321', 'SUPABASE_SECRET_KEY' => 'not-this-stack'], 'supabase-seed-users');

        $this->assertSame(0, $make->getExitCode(), $make->getErrorOutput());
        $this->assertSame(
            ['pnpm exec tsx scripts/worktree-stack.ts coords', 'pnpm exec tsx scripts/seed-test-users.ts'],
            \array_slice($this->fixture->calls('tool-calls'), -2),
        );
        $admin = $this->fixture->adminWorktree();
        $this->assertSame(
            ["{$admin} | ", "{$admin} | SUPABASE_SECRET_KEY=stub-secret SUPABASE_URL=http://127.0.0.1:40021 "],
            \array_slice($this->fixture->calls('pnpm-env'), -2),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function incompleteCoords(): iterable
    {
        yield 'no SUPABASE_URL' => ["SUPABASE_SECRET_KEY=stub-secret\n"];
        yield 'no SUPABASE_SECRET_KEY' => ["SUPABASE_URL=http://127.0.0.1:40021\n"];
    }

    #[Test]
    #[DataProvider('incompleteCoords')]
    public function supabase_seed_users_refuses_coordinates_missing_a_key_and_never_seeds(string $coords): void
    {
        $this->fixture->pair();
        $this->fixture->stack(40021, 40022, self::OWN);
        $this->fixture->coords($coords);

        $make = $this->fixture->make($this->fixture->worktree, ['SUPABASE_URL' => 'http://127.0.0.1:54321', 'SUPABASE_SECRET_KEY' => 'not-this-stack'], 'supabase-seed-users');

        $this->assertNotSame(0, $make->getExitCode());
        $this->assertStringContainsString('the paired stack coordinates lack SUPABASE_URL or SUPABASE_SECRET_KEY', $make->getErrorOutput());
        $this->assertNotContains('pnpm exec tsx scripts/seed-test-users.ts', $this->fixture->calls('tool-calls'));
    }

    #[Test]
    public function supabase_status_prints_the_paired_status_json(): void
    {
        $this->fixture->pair();
        $this->fixture->stack(40021, 40022, self::OWN);

        $make = $this->fixture->make($this->fixture->worktree, ['AUTH_HOOK_SECRET' => 'not-this-stack', 'SUPABASE_PROJECT_ID' => 'not-this-stack'], 'supabase-status');

        $this->assertSame(0, $make->getExitCode(), $make->getErrorOutput());
        $this->assertStringContainsString('"API_URL":"http:\/\/127.0.0.1:40021"', $make->getOutput());
    }

    #[Test]
    public function a_paired_db_reset_full_refuses_a_stopped_stack_before_resetting(): void
    {
        $this->fixture->pair();
        $this->fixture->status(null, (string) \file_get_contents(\dirname(__DIR__, 2) . '/Fixtures/supabase-status/stopped-removed.stderr'), 1);

        $make = $this->fixture->make($this->fixture->worktree, [], 'db-reset-full');

        $this->assertNotSame(0, $make->getExitCode());
        $this->assertStringContainsString('is stopped; run make supabase-start', $make->getErrorOutput());
        $this->assertSame(['pnpm exec supabase status -o json'], $this->fixture->calls('tool-calls'), 'no db:setup-local');
        $this->assertSame([], $this->fixture->calls('php-calls'));
    }

    private function pair(string $path): Process
    {
        return $this->fixture->run($this->fixture->worktree, [], 'make', '--no-print-directory', 'pair', "WITH={$path}");
    }

    private function pairFile(): ?string
    {
        $file = "{$this->fixture->worktree}/tmp/alz-admin-pair";

        return \is_file($file) ? (string) \file_get_contents($file) : null;
    }

    /**
     * @return list<string>
     */
    private function composeCalls(): array
    {
        return \array_values(\preg_grep('/^compose /', $this->fixture->calls('docker-calls')) ?: []);
    }

    /**
     * GNU Make 3.81 prints `[target] Error N`, 4.x `[Makefile:LINE: target] Error N`.
     */
    private function assertMakeError(int $code, string $target, Process $make): void
    {
        $this->assertMatchesRegularExpression('/\[(?:\S+:\d+: )?' . \preg_quote($target, '/') . "\\] Error {$code}\\b/", $make->getErrorOutput());
    }
}
