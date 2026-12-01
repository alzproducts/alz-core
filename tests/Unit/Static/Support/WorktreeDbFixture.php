<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * A main checkout and a linked worktree holding the real Makefile, bin/worktree-db, bin/stack and its Supabase pin file, run under `env -i` with a
 * stub-only PATH: `docker` answers for the worktree's Postgres while it is up, and `php` logs the connection Laravel would
 * build (a process-env key, even blank, over the checkout's .env). Every .env names the main database, 127.0.0.1:54322.
 * `composer`, `pnpm` and `psql` log to tool-calls; bin/install-git-hooks is the real one, writing the fixture's own hooks.
 */
final readonly class WorktreeDbFixture
{
    public const int PORT = 55001;

    public const string PASSWORD = 'stub-worktree-password';

    public const string MAIN_CONNECTION = 'host=127.0.0.1 port=54322 user=postgres password=postgres url=';

    public const string OWN_CONNECTION = 'host=127.0.0.1 port=' . self::PORT . ' user=postgres password=' . self::PASSWORD . ' url=';

    public const string ADMIN_COMMITTED_ID = 'fixturecommittedid';

    public const string ADMIN_WORKTREE_ID = 'alz-admin-wt-fixture';

    public const string ENV = "APP_ENV=local\nDB_CONNECTION=pgsql\nDB_HOST=127.0.0.1\nDB_PORT=54322\nDB_DATABASE=postgres\nDB_USERNAME=postgres\nDB_PASSWORD=postgres\nDB_URL=\n";

    private const string DOCKER = <<<'SH'
        #!/bin/sh
        S="$(cd "$(dirname "$0")/.." && pwd -P)"
        echo "$*" >>"$S/docker-calls"
        if [ "$1" = ps ]; then
            for a in "$@"; do case "$a" in publish=*) cat "$S/labels/${a#publish=}" 2>/dev/null; exit 0 ;; esac; done
        fi
        [ -f "$S/db-up" ] || { [ "$1" = compose ] && exit 1; exit 0; }
        case "$1" in
            ps) echo stub-container ;;
            wait) echo 0 ;;
            inspect) case "$3" in *ExitCode*) echo 'exited 0' ;; *) echo running ;; esac ;;
            compose) case " $* " in *' port pgsql 5432 '*) echo "127.0.0.1:$(cat "$S/db-up")" ;; esac ;;
        esac
        exit 0
        SH;

    private const string PHP = <<<'SH'
        #!/bin/sh
        S="$(cd "$(dirname "$0")/.." && pwd -P)"
        val() {
            if eval "[ -n \"\${$1+x}\" ]"; then eval "printf '%s' \"\$$1\""
            elif [ -f .env ]; then sed -n "s/^$1=//p" .env | tail -1 | tr -d '\n'; fi
        }
        echo "$* | host=$(val DB_HOST) port=$(val DB_PORT) user=$(val DB_USERNAME) password=$(val DB_PASSWORD) url=$(val DB_URL)" >>"$S/php-calls"
        exit 0
        SH;

    private const string LOGGER = <<<'SH'
        #!/bin/sh
        S="$(cd "$(dirname "$0")/.." && pwd -P)"
        echo "$(basename "$0") $*" >>"$S/tool-calls"
        exit 0
        SH;

    /**
     * Logs like LOGGER, plus its cwd and the SUPABASE_* and AUTH_HOOK_SECRET keys it was handed (ALZ_CORE_PATH on db:setup-local);
     * status answers from status/, which `supabase:start` replaces with status-started/ when there is one.
     */
    private const string PNPM = <<<'SH'
        #!/bin/sh
        S="$(cd "$(dirname "$0")/.." && pwd -P)"
        echo "pnpm $*" >>"$S/tool-calls"
        echo "$(pwd -P) | $(env | grep -E '^(SUPABASE_[A-Z_]*|AUTH_HOOK_SECRET)=' | sort | tr '\n' ' ')" >>"$S/pnpm-env"
        [ "$*" != 'db:setup-local' ] || echo "ALZ_CORE_PATH=${ALZ_CORE_PATH:-}" >>"$S/pnpm-env"
        if [ "$*" = 'supabase:start' ] && [ -d "$S/status-started" ]; then
            rm -rf "$S/status" && mv "$S/status-started" "$S/status"
        fi
        if [ "$*" = 'exec tsx scripts/worktree-stack.ts coords' ]; then
            if [ -f "$S/coords" ]; then cat "$S/coords"; else printf 'DB_PORT=40022\nSUPABASE_URL=http://127.0.0.1:40021\nSUPABASE_SECRET_KEY=stub-secret\n'; fi
        fi
        if [ "$*" = 'exec supabase status -o json' ]; then
            [ ! -f "$S/status/stderr" ] || cat "$S/status/stderr" >&2
            [ ! -f "$S/status/json" ] || cat "$S/status/json"
            exit "$(cat "$S/status/code" 2>/dev/null || echo 0)"
        fi
        exit 0
        SH;

    private const string CHANGED_TESTS = <<<'SH'
        #!/bin/sh
        # intentional: stands in for bin/changed-tests, which needs origin/HEAD; it selects one test.
        [ "$1" = --phpunit-config ] && echo '<phpunit/>' >"$2"
        SH;

    public string $root;

    public string $main;

    public string $worktree;

    public string $stubs;

    public function __construct()
    {
        $this->root = self::copy(self::template('main', self::build(...)), 'worktree-db', 'main', 'wt', 'bin', 'home');
        $this->main = "{$this->root}/main";
        $this->worktree = "{$this->root}/wt";
        $this->stubs = "{$this->root}/bin";
        self::relink($this->root, $this->main, $this->worktree);

        foreach ([$this->main, $this->worktree] as $checkout) {
            \file_put_contents("{$checkout}/.env", self::ENV);
        }

        \mkdir("{$this->worktree}/tmp/stack", 0o700, true);
        \file_put_contents("{$this->worktree}/tmp/stack/compose.env", "STACK_PROJECT=stub\nSTACK_DB_PASSWORD=" . self::PASSWORD . "\n");
    }

    public function remove(): void
    {
        if ((new Process(['rm', '-rf', $this->root]))->run() === 0) {
            return;
        }

        // intentional: under load a straggling write can refill a directory mid-delete ("Directory not empty"); one retry clears it.
        \usleep(200_000);
        (new Process(['rm', '-rf', $this->root]))->mustRun();
    }

    public function dbUp(int $port = self::PORT): void
    {
        \file_put_contents("{$this->root}/db-up", (string) $port);
    }

    /**
     * An alz-admin main checkout and one linked worktree, set up with its own stack identity (ADM-96).
     */
    public function admin(): void
    {
        $template = self::template('admin', self::buildAdmin(...));
        (new Process(['cp', '-RP', "{$template}/admin", "{$template}/admin-wt", $this->root]))->mustRun();
        self::relink($this->root, $this->adminMain(), $this->adminWorktree());
        \file_put_contents("{$this->adminWorktree()}/supabase/.env", 'SUPABASE_PROJECT_ID=' . self::ADMIN_WORKTREE_ID . "\nAUTH_HOOK_SECRET=own\n");
    }

    public function adminMain(): string
    {
        return "{$this->root}/admin";
    }

    public function adminWorktree(): string
    {
        return "{$this->root}/admin-wt";
    }

    public function pair(?string $path = null): void
    {
        \file_put_contents("{$this->worktree}/tmp/alz-admin-pair", ($path ?? $this->adminWorktree()) . "\n");
    }

    /**
     * What the stub `pnpm exec tsx scripts/worktree-stack.ts coords` prints, in place of its default coordinates.
     */
    public function coords(string $lines): void
    {
        \file_put_contents("{$this->root}/coords", $lines);
    }

    /**
     * What the stub `pnpm exec supabase status -o json` prints and exits with.
     */
    public function status(?string $json, string $stderr = '', int $code = 0): void
    {
        $dir = "{$this->root}/status";

        if (!\is_dir($dir)) {
            \mkdir($dir, 0o700, true);
        }

        $json === null ? (new Process(['rm', '-f', "{$dir}/json"]))->mustRun() : \file_put_contents("{$dir}/json", $json);
        \file_put_contents("{$dir}/stderr", $stderr);
        \file_put_contents("{$dir}/code", (string) $code);
    }

    /**
     * A running stack's status: API_URL and DB_URL on the given ports, each published by a container with that label.
     */
    public function stack(int $apiPort, int $dbPort, string $label): void
    {
        $this->status((string) \json_encode(['API_URL' => "http://127.0.0.1:{$apiPort}", 'DB_URL' => "postgresql://postgres:postgres@127.0.0.1:{$dbPort}/postgres"]));
        $this->publish($apiPort, $label);
        $this->publish($dbPort, $label);
    }

    /**
     * A stopped stack (the pinned CLI's not-running stderr, exit 1) that `pnpm supabase:start` brings up as stack() would.
     */
    public function stoppedUntilStart(int $apiPort, int $dbPort, string $label): void
    {
        $this->stack($apiPort, $dbPort, $label);
        (new Process(['mv', "{$this->root}/status", "{$this->root}/status-started"]))->mustRun();
        $this->status(null, (string) \file_get_contents(\dirname(__DIR__, 3) . '/Fixtures/supabase-status/stopped-not-running.stderr'), 1);
    }

    /**
     * The containers `docker ps --filter publish=<port>` lists, by their com.supabase.cli.project label ('' for none).
     */
    public function publish(int $port, string ...$labels): void
    {
        if (!\is_dir("{$this->root}/labels")) {
            \mkdir("{$this->root}/labels", 0o700, true);
        }

        \file_put_contents("{$this->root}/labels/{$port}", \implode('', \array_map(static fn(string $label): string => "label={$label}\n", $labels)));
    }

    /**
     * @param array<string, string> $env
     */
    public function run(string $cwd, array $env, string ...$command): Process
    {
        $pairs = ["PATH={$this->stubs}:/usr/bin:/bin", "HOME={$this->root}/home"];

        foreach ($env as $key => $value) {
            $pairs[] = "{$key}={$value}";
        }

        $process = new Process(['/usr/bin/env', '-i', ...$pairs, ...\array_values($command)], $cwd);
        $process->setTimeout(120);
        $process->run();

        return $process;
    }

    /**
     * @param array<string, string> $env
     */
    public function make(string $cwd, array $env, string $target): Process
    {
        return $this->run($cwd, $env, 'make', '--no-print-directory', $target, "EXEC={$this->stubs}/php", "ALZ_ADMIN={$this->adminMain()}");
    }

    /**
     * @return list<string> each php call's connection, as host=… port=… user=… password=… url=…
     */
    public function connections(): array
    {
        return \array_map(static fn(string $call): string => \explode(' | ', $call, 2)[1] ?? '', $this->calls('php-calls'));
    }

    /**
     * @return list<string>
     */
    public function calls(string $log): array
    {
        $file = "{$this->root}/{$log}";

        return \is_file($file) ? \explode("\n", \mb_rtrim((string) \file_get_contents($file), "\n")) : [];
    }

    public function clearCalls(): void
    {
        foreach (['php-calls', 'docker-calls', 'tool-calls', 'pnpm-env'] as $log) {
            (new Process(['rm', '-f', "{$this->root}/{$log}"]))->mustRun();
        }
    }

    /**
     * The per-process template root $build makes on first use; tests copy it, so each still gets its own root.
     *
     * @param callable(string): void $build
     */
    private static function template(string $name, callable $build): string
    {
        /** @var array<string, string> $templates */
        static $templates = [];

        if (isset($templates[$name]) && \is_dir($templates[$name])) {
            return $templates[$name];
        }

        $root = \sys_get_temp_dir() . '/worktree-db-template-' . \bin2hex(\random_bytes(6));
        \mkdir($root, 0o700, true);
        $root = (string) \realpath($root);

        try {
            $build($root);
        } catch (Throwable $failure) {
            (new Process(['rm', '-rf', $root]))->run();

            throw $failure;
        }

        \register_shutdown_function(static fn(): int => (new Process(['rm', '-rf', $root]))->run());

        return $templates[$name] = $root;
    }

    private static function build(string $root): void
    {
        foreach (['bin', 'home', 'main/bin', 'main/database/baseline'] as $dir) {
            \mkdir("{$root}/{$dir}", 0o700, true);
        }

        foreach (['docker' => self::DOCKER, 'php' => self::PHP, 'composer' => self::LOGGER, 'pnpm' => self::PNPM, 'psql' => self::LOGGER] as $name => $script) {
            WarmExecutables::link($script, "{$root}/bin/{$name}");
        }

        $repo = \dirname(__DIR__, 4);

        foreach (['Makefile', 'database/baseline/versions.env'] as $file) {
            \copy("{$repo}/{$file}", "{$root}/main/{$file}");
        }

        foreach (['worktree-db', 'supabase-pair', 'stack', 'install-env', 'install-git-hooks'] as $script) {
            WarmExecutables::link((string) \file_get_contents("{$repo}/bin/{$script}"), "{$root}/main/bin/{$script}", (int) \fileperms("{$repo}/bin/{$script}") & 0o777);
        }

        WarmExecutables::link(self::CHANGED_TESTS, "{$root}/main/bin/changed-tests");
        self::git($root, "{$root}/main", 'init', '-q');
        self::git($root, "{$root}/main", 'add', 'Makefile', 'bin', 'database');
        self::git($root, "{$root}/main", '-c', 'user.name=t', '-c', 'user.email=t@example.test', '-c', 'core.hooksPath=/dev/null', 'commit', '-qm', 'fixture');
        self::git($root, "{$root}/main", 'worktree', 'add', '-q', "{$root}/wt", '-b', 'wt');
    }

    private static function buildAdmin(string $root): void
    {
        $main = "{$root}/admin";
        \mkdir("{$root}/home", 0o700, true);
        \mkdir("{$main}/supabase", 0o700, true);
        \mkdir("{$main}/scripts", 0o700, true);
        \file_put_contents("{$main}/supabase/config.toml", 'project_id = "' . self::ADMIN_COMMITTED_ID . "\"\n\n[auth.third_party.firebase]\nproject_id = \"not-this-one\"\n");
        \file_put_contents("{$main}/scripts/worktree-stack.ts", "export {};\n");
        self::git($root, $main, 'init', '-q');
        self::git($root, $main, 'add', '.');
        self::git($root, $main, '-c', 'user.name=t', '-c', 'user.email=t@example.test', '-c', 'core.hooksPath=/dev/null', 'commit', '-qm', 'admin');
        self::git($root, $main, 'worktree', 'add', '-q', "{$root}/admin-wt", '-b', 'wt');
    }

    /**
     * A fresh root holding a portable copy (`cp -RP`, links kept as links) of the template's named entries.
     */
    private static function copy(string $template, string $prefix, string ...$entries): string
    {
        $root = \sys_get_temp_dir() . "/{$prefix}-" . \bin2hex(\random_bytes(6));
        \mkdir($root, 0o700, true);
        $root = (string) \realpath($root);
        (new Process(['cp', '-RP', ...\array_map(static fn(string $entry): string => "{$template}/{$entry}", $entries), $root]))->mustRun();

        return $root;
    }

    /**
     * Points a copied main checkout and its linked worktree at each other instead of at the template.
     *
     * intentional: the copy's gitdir is written first so `git worktree repair` has one inconsistency to fix, inside the
     * copy; with both pointers still on the (valid) template, a git older than this machine's can rewrite the template.
     */
    private static function relink(string $root, string $main, string $worktree): void
    {
        $admin = "{$main}/.git/worktrees/" . \basename($worktree);
        \file_put_contents("{$admin}/gitdir", "{$worktree}/.git\n");
        self::git($root, $main, 'worktree', 'repair', $worktree);

        if (\mb_trim((string) \file_get_contents("{$worktree}/.git")) !== "gitdir: {$admin}" || \mb_trim((string) \file_get_contents("{$admin}/gitdir")) !== "{$worktree}/.git") {
            throw new RuntimeException("git worktree repair left {$worktree} pointing outside its fixture copy");
        }
    }

    private static function git(string $root, string $cwd, string ...$arguments): void
    {
        (new Process(['git', ...\array_values($arguments)], $cwd, ['HOME' => "{$root}/home", ...GitHooksInstalledCheck::cleanGitEnv()]))->mustRun();
    }
}
