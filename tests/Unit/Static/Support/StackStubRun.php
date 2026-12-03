<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

use Symfony\Component\Process\Process;

/**
 * A copy of the real bin/stack inside a fixture git worktree, with `docker` and `curl` stubs first on PATH that record
 * each call and keep the stack's labelled resources as files, one directory per kind. The repo's bin/supabase-pair and
 * bin/worktree-db are knob-driven stubs: unpaired by default, paired once the `pair-checkout` knob is 0.
 */
final readonly class StackStubRun
{
    public const array KINDS = ['container', 'network', 'volume', 'image'];

    public const string CHOKIDAR = '5.0.0';

    private const array TOOLS = [
        'awk', 'basename', 'bash', 'cat', 'chmod', 'curl', 'cut', 'dirname', 'docker', 'env', 'git', 'grep', 'head', 'jq', 'mkdir',
        'openssl', 'perl', 'rm', 'sed', 'sh', 'shasum', 'sort', 'tail', 'tr', 'wc',
    ];

    private const string DOCKER = <<<'SH'
        #!/bin/sh
        # resources/<kind>/<project>__<name> is one labelled resource; knobs/<name> scripts an answer.
        S="$(cd "$(dirname "$0")/.." && pwd -P)"
        echo "$@" >>"$S/docker-calls"
        knob() { cat "$S/knobs/$1" 2>/dev/null; }
        list() {
            kind="$1"; shift; project=''; service=''
            for a in "$@"; do
                case "$a" in
                    label=com.docker.compose.project=*) project="${a#label=com.docker.compose.project=}" ;;
                    label=com.docker.compose.service=*) service="${a#label=com.docker.compose.service=}" ;;
                esac
            done
            for f in "$S/resources/$kind/${project}__${service:-}"*; do
                [ -e "$f" ] && basename "$f"
            done
            exit 0
        }
        remove() { kind="$1"; shift; [ "$(knob sticky)" = "$kind" ] && exit 0; for a in "$@"; do case "$a" in -*) ;; *) rm -f "$S/resources/$kind/$a" ;; esac; done; exit 0; }
        case "$1 $2" in
            "info "*) [ "$(knob fail)" = info ] && exit 1; exit 0 ;;
            "wait "*) knob "wait-${2##*__}" || echo 0; exit 0 ;;
            "ps "*) [ "$(knob fail)" = ps ] && exit 1; list container "$@" ;;
            "rm "*) shift; remove container "$@" ;;
            "network ls" | "volume ls" | "image ls") list "$@" ;;
            "network rm" | "volume rm" | "image rm") k="$1"; shift 2; remove "$k" "$@" ;;
            "image inspect")
                # The alz.dev.inputs label the build stored for alz-dev-local:<project>; no image exits 1, as docker does.
                for a in "$@"; do case "$a" in alz-dev-local:*) f="$S/resources/image/${a#alz-dev-local:}__local" ;; esac; done
                [ -e "${f:-/nonexistent}" ] || { echo 'Error: No such image' >&2; exit 1; }
                cat "$f"
                exit 0
                ;;
            "inspect "*)
                svc="${4##*__}"
                knob "state-$svc" && exit 0
                case "$svc" in seed | auth-migrate | realtime-migrate) [ "$3" = '{{.State.Status}} {{.State.ExitCode}}' ] && echo 'exited 0' && exit 0 ;; esac
                [ "$3" = '{{.State.Status}}' ] && echo running || echo 'running 0 healthy'
                exit 0
                ;;
            "build "*)
                project=''; kind=runtime; inputs=''
                for a in "$@"; do
                    case "$a" in
                        com.docker.compose.project=*) project="${a#com.docker.compose.project=}" ;;
                        alz.dev.inputs=*) inputs="${a#alz.dev.inputs=}" ;;
                        */Dockerfile.local) kind=local ;;
                    esac
                done
                echo "$inputs" >"$S/resources/image/${project}__$kind"
                [ "$(knob fail)" = "build-$kind" ] && echo "stub $kind build error" && exit 1
                exit 0
                ;;
        esac
        [ "$1" = compose ] || exit 1
        env | grep '^STACK_' >>"$S/compose-stack-env"
        project="$3"; shift 3; paired=no
        while :; do
            case "$1" in
                -f) case "$2" in *paired*) paired=yes ;; esac; shift 2 ;;
                --project-directory | --profile | --env-file) shift 2 ;;
                *) break ;;
            esac
        done
        verb="$1"; shift
        case "$verb" in
            up)
                case " $* " in
                    *' app '* | *' worker '*)
                        for s in app worker redis; do : >"$S/resources/container/${project}__$s"; done
                        if [ "$paired" = yes ]; then : >"$S/resources/container/${project}__relay"
                        else for s in seed pgsql auth-migrate realtime-migrate; do : >"$S/resources/container/${project}__$s"; done; fi
                        ;;
                    *) for s in pgsql auth-migrate realtime-migrate; do case " $* " in *" $s "*) : >"$S/resources/container/${project}__$s" ;; esac; done ;;
                esac
                : >"$S/resources/network/${project}__default"
                : >"$S/resources/volume/${project}__data"
                [ "$(knob fail)" = up ] && exit 1
                ;;
            down) for k in container network volume; do [ "$(knob sticky)" = "$k" ] || rm -f "$S/resources/$k/${project}__"*; done ;;
            port) [ "$(knob fail)" = port ] || knob "port-$1" || echo 127.0.0.1:5000 ;;
            logs) echo "stub log of $*" ;;
            exec)
                case " $* " in
                    *' sh '*)
                        while [ "$1" != sh ]; do shift; done
                        SUPABASE_LOCAL_BYPASS_SECRET=stub-secret exec "$@"
                        ;;
                esac
                [ "$(knob fail)" = exec ] && echo 'stub exec error' && exit 1
                echo "stub exec $*"
                ;;
        esac
        exit 0
        SH;

    /** Logs its argv (`-r` alone for inline code) and the DB keys it was handed, the password as set or unset only. */
    private const string PHP = <<<'SH'
        #!/bin/sh
        S="$(cd "$(dirname "$0")/.." && pwd -P)"
        args="$*"; [ "$1" = -r ] && args=-r
        echo "$args | DB_HOST=${DB_HOST-unset} DB_PORT=${DB_PORT-unset} DB_URL=${DB_URL-unset} DB_PASSWORD=${DB_PASSWORD:+set}" >>"$S/php-calls"
        echo "${APP_CONFIG_CACHE-unset} $([ -e "${APP_CONFIG_CACHE:-/nonexistent}" ] && echo exists || echo absent)" >>"$S/php-config-cache"
        [ "$(cat "$S/knobs/fail" 2>/dev/null)" = php ] && echo 'stub php error' >&2 && exit 1
        [ "$1" = -r ] && cat "$S/knobs/php-r" 2>/dev/null
        exit 0
        SH;

    /** The paired stack's keys the `pair-env` knob replaces. */
    public const string PAIRED_ENV = "DB_CONNECTION=pgsql\nDB_HOST=127.0.0.1\nDB_PORT=40022\nDB_DATABASE=postgres\nDB_USERNAME=postgres\nDB_PASSWORD=stub-paired\nDB_SSLMODE=disable\nDB_URL=\nSUPABASE_URL=http://127.0.0.1:40021\n";

    /** `checkout` exits with the `pair-checkout` knob (78, unpaired, by default); `env` prints the `pair-env` knob. */
    private const string PAIR = <<<'SH'
        #!/bin/sh
        S="$(cd "$(dirname "$0")/../.." && pwd -P)"
        echo "$*" >>"$S/pair-calls"
        knob() { cat "$S/knobs/$1" 2>/dev/null; }
        case "$1" in
            checkout)
                code="$(knob pair-checkout)"; code="${code:-78}"
                [ "$code" = 0 ] && echo /stub/alz-admin && exit 0
                echo 'stub pair checkout refusal' >&2
                exit "$code"
                ;;
            env)
                code="$(knob pair-env-code)"
                [ -n "$code" ] && echo 'stub pair env refusal' >&2 && exit "$code"
                knob pair-env
                exit 0
                ;;
        esac
        exit 64
        SH;

    /** `--is-worktree` prints the `is-worktree` knob, 1 by default. */
    private const string WORKTREE_DB = <<<'SH'
        #!/bin/sh
        S="$(cd "$(dirname "$0")/../.." && pwd -P)"
        [ "$1" = --is-worktree ] || exit 64
        cat "$S/knobs/is-worktree" 2>/dev/null || echo 1
        SH;

    private const string CURL = <<<'SH'
        #!/bin/sh
        S="$(cd "$(dirname "$0")/.." && pwd -P)"
        for a in "$@"; do printf '%s\n' "$a"; done >"$S/curl-argv"
        cat >"$S/curl-stdin"
        printf 'stub body\nstatus=200\n'
        SH;

    public string $root;

    public string $repo;

    public string $script;

    public string $project;

    public function __construct()
    {
        $root = \sys_get_temp_dir() . '/stack-stub-' . \bin2hex(\random_bytes(6));
        \mkdir($root, 0o700, true);
        $this->root = (string) \realpath($root);
        $this->repo = "{$this->root}/repo";
        $this->script = "{$this->repo}/bin/stack";
        $this->project = 'alz-dev-repo-' . \mb_substr(\hash('sha256', $this->repo), 0, 8);

        foreach (['bin', 'repo', 'knobs', ...\array_map(static fn(string $kind): string => "resources/{$kind}", self::KINDS)] as $dir) {
            \mkdir("{$this->root}/{$dir}", 0o700, true);
        }

        foreach (['docker' => self::DOCKER, 'curl' => self::CURL, 'php' => self::PHP] as $name => $script) {
            WarmExecutables::link($script, "{$this->root}/bin/{$name}");
        }

        (new Process(['git', 'init', '-q'], $this->repo, GitHooksInstalledCheck::cleanGitEnv()))->mustRun();
        \mkdir("{$this->repo}/bin", 0o700, true);
        $stack = \dirname(__DIR__, 4) . '/bin/stack';
        WarmExecutables::link((string) \file_get_contents($stack), $this->script, (int) \fileperms($stack) & 0o777);

        foreach (['supabase-pair' => self::PAIR, 'worktree-db' => self::WORKTREE_DB] as $name => $script) {
            WarmExecutables::link($script, "{$this->repo}/bin/{$name}");
        }

        $this->knob('pair-env', self::PAIRED_ENV);
        $this->write('vendor/autoload.php', "<?php\n");
        $this->write('database/baseline/versions.env', "SUPABASE_POSTGRES_VERSION=1.0.0\nSUPABASE_AUTH_VERSION=v1.0.0\nSUPABASE_REALTIME_VERSION=v1.0.0\n");
        $this->write('package-lock.json', '{"packages": {"node_modules/chokidar": {"version": "' . self::CHOKIDAR . '"}}}');
        $this->write('Dockerfile', "FROM stub AS runtime\n");
        $this->write('Dockerfile.local', "FROM \${RUNTIME_IMAGE}\n");
        $this->write('compose.local.paired.yaml', "services: {}\n");
    }

    /**
     * A PATH of symlinks to the tools bin/stack and the stubs use, minus one, so a missing tool can be simulated.
     */
    public function pathWithout(string $tool): string
    {
        $dir = "{$this->root}/path-without-{$tool}";
        \mkdir($dir, 0o700, true);
        $system = \explode(':', (string) \getenv('PATH'));

        foreach (self::TOOLS as $name) {
            if ($name === $tool) {
                continue;
            }

            foreach (["{$this->root}/bin", ...$system] as $candidate) {
                if (\is_file("{$candidate}/{$name}") && \is_executable("{$candidate}/{$name}")) {
                    \symlink("{$candidate}/{$name}", "{$dir}/{$name}");

                    break;
                }
            }
        }

        return $dir;
    }

    public function remove(): void
    {
        (new Process(['rm', '-rf', $this->root]))->mustRun();
    }

    public function write(string $path, ?string $contents): void
    {
        $file = "{$this->repo}/{$path}";

        if ($contents === null) {
            (new Process(['rm', '-f', $file]))->mustRun();

            return;
        }

        if (!\is_dir(\dirname($file))) {
            \mkdir(\dirname($file), 0o700, true);
        }

        \file_put_contents($file, $contents);
    }

    public function read(string $path): string
    {
        return (string) \file_get_contents("{$this->repo}/{$path}");
    }

    public function knob(string $name, string $value): void
    {
        \file_put_contents("{$this->root}/knobs/{$name}", $value);
    }

    /**
     * @param array<string, string> $env
     */
    public function stack(array $env, string ...$arguments): Process
    {
        $process = new Process(
            [$this->script, ...\array_values($arguments)],
            $this->repo,
            ['PATH' => "{$this->root}/bin:" . \getenv('PATH'), 'ALZ_STACK_PORT' => false, 'ALZ_ADMIN' => false, ...GitHooksInstalledCheck::cleanGitEnv(), ...$env],
        );
        $process->run();

        return $process;
    }

    /**
     * @return list<string> every resource of that project, as <kind>/<project>__<name>
     */
    public function resources(string $project): array
    {
        $found = [];

        foreach (self::KINDS as $kind) {
            foreach (\glob("{$this->root}/resources/{$kind}/{$project}__*") ?: [] as $file) {
                $found[] = "{$kind}/" . \basename($file);
            }
        }

        return $found;
    }

    public function addResource(string $kind, string $project, string $name): void
    {
        \file_put_contents("{$this->root}/resources/{$kind}/{$project}__{$name}", '');
    }

    public function calls(): string
    {
        return \is_file("{$this->root}/docker-calls") ? (string) \file_get_contents("{$this->root}/docker-calls") : '';
    }

    public function phpCalls(): string
    {
        return \is_file("{$this->root}/php-calls") ? (string) \file_get_contents("{$this->root}/php-calls") : '';
    }

    /** Per php call: the APP_CONFIG_CACHE it was handed and whether that file existed. */
    public function phpConfigCaches(): string
    {
        return \is_file("{$this->root}/php-config-cache") ? (string) \file_get_contents("{$this->root}/php-config-cache") : '';
    }

    /** Every STACK_* key a compose call inherited from its process env, one per line. */
    public function composeStackEnv(): string
    {
        return \is_file("{$this->root}/compose-stack-env") ? (string) \file_get_contents("{$this->root}/compose-stack-env") : '';
    }

    public function pairCalls(): string
    {
        return \is_file("{$this->root}/pair-calls") ? (string) \file_get_contents("{$this->root}/pair-calls") : '';
    }

    /**
     * Pairs the checkout: bin/supabase-pair checkout succeeds and env prints PAIRED_ENV.
     */
    public function pair(): void
    {
        $this->knob('pair-checkout', '0');
    }

    public function clearCalls(): void
    {
        \file_put_contents("{$this->root}/docker-calls", '');
    }

    /**
     * @return list<string>
     */
    public function curlArgv(): array
    {
        return \explode("\n", \mb_rtrim((string) \file_get_contents("{$this->root}/curl-argv"), "\n"));
    }

    public function curlStdin(): string
    {
        return (string) \file_get_contents("{$this->root}/curl-stdin");
    }
}
