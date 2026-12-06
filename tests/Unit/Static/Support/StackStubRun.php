<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

use RuntimeException;
use Symfony\Component\Process\Process;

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
        # resources/<kind>/<project>__<name> is one labelled resource, resources/image/shared__<tag> one shared image;
        # knobs/<name> scripts an answer.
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
        remove() {
            kind="$1"; shift; [ "$(knob sticky)" = "$kind" ] && exit 0
            for a in "$@"; do
                case "$a" in
                    -*) ;;
                    alz-dev-*:*)
                        [ "$(knob image-in-use)" = "$a" ] && echo "Error: image is being used by a running container" >&2 && exit 1
                        rm -f "$S/resources/$kind/shared__$a" ;;
                    *) rm -f "$S/resources/$kind/$a" ;;
                esac
            done
            exit 0
        }
        case "$1 $2" in
            "info "*) [ "$(knob fail)" = info ] && exit 1; exit 0 ;;
            "wait "*) knob "wait-${2##*__}" || echo 0; exit 0 ;;
            "ps "*) [ "$(knob fail)" = ps ] && exit 1; list container "$@" ;;
            "rm "*) shift; remove container "$@" ;;
            "network ls" | "volume ls" | "image ls") list "$@" ;;
            "network rm" | "volume rm" | "image rm") k="$1"; shift 2; remove "$k" "$@" ;;
            "image inspect")
                # The alz.dev.inputs label the build stored for that tag; no image exits 1, as docker does.
                for a in "$@"; do case "$a" in alz-dev-*:*) f="$S/resources/image/shared__$a" ;; esac; done
                [ -e "${f:-/nonexistent}" ] || { echo 'Error: No such image' >&2; exit 1; }
                cat "$f"
                exit 0
                ;;
            "inspect "*)
                svc="${4##*__}"
                knob "state-$svc" && exit 0
                [ "$3" = '{{.Config.Image}}' ] && cat "$S/resources/container/$4" 2>/dev/null && exit 0
                case "$svc" in seed | pgsql-init | auth-migrate | realtime-migrate) [ "$3" = '{{.State.Status}} {{.State.ExitCode}}' ] && echo 'exited 0' && exit 0 ;; esac
                [ "$3" = '{{.State.Status}}' ] && echo running || echo 'running 0 healthy'
                exit 0
                ;;
            "stop "*) [ "$(knob fail)" = stop ] && exit 1; exit 0 ;;
            "commit "*)
                [ "$(knob fail)" = commit ] && echo 'stub commit error' && exit 1
                for a in "$@"; do tag="$a"; done
                : >"$S/resources/image/shared__$tag"
                exit 0
                ;;
            "build "*)
                tag=''; kind=runtime; inputs=''; prev=''
                for a in "$@"; do
                    case "$a" in
                        alz.dev.inputs=*) inputs="${a#alz.dev.inputs=}" ;;
                        */Dockerfile.local) kind=local ;;
                    esac
                    [ "$prev" = -t ] && tag="$a"
                    prev="$a"
                done
                echo "$inputs" >"$S/resources/image/shared__$tag"
                [ "$(knob fail)" = "build-$kind" ] && echo "stub $kind build error" && exit 1
                exit 0
                ;;
        esac
        [ "$1" = compose ] || exit 1
        env | grep '^STACK_' >>"$S/compose-stack-env"
        project="$3"; shift 3; paired=no; envfile=/dev/null
        while :; do
            case "$1" in
                -f) case "$2" in *paired*) paired=yes ;; esac; shift 2 ;;
                --env-file) envfile="$2"; shift 2 ;;
                --project-directory | --profile) shift 2 ;;
                *) break ;;
            esac
        done
        # The pgsql container records the image it was created from, which docker inspect {{.Config.Image}} reads back.
        baked() { [ -e "$S/resources/container/${project}__$1" ] && sed -n "s/^STACK_PGSQL_IMAGE=//p" "$envfile" >"$S/resources/container/${project}__$1"; }
        verb="$1"; shift
        case "$verb" in
            up)
                case " $* " in
                    *' app '* | *' worker '*)
                        for s in app worker redis; do : >"$S/resources/container/${project}__$s"; done
                        if [ "$paired" = yes ]; then : >"$S/resources/container/${project}__relay"; : >"$S/resources/image/shared__$(sed -n "s/^STACK_RELAY_IMAGE=//p" "$envfile")"
                        else for s in seed pgsql pgsql-init; do : >"$S/resources/container/${project}__$s"; done; baked pgsql; fi
                        ;;
                    *' seed '*) for s in seed pgsql pgsql-init redis; do : >"$S/resources/container/${project}__$s"; done; baked pgsql ;;
                    *) for s in pgsql pgsql-init auth-migrate realtime-migrate; do case " $* " in *" $s "*) : >"$S/resources/container/${project}__$s" ;; esac; done; baked pgsql ;;
                esac
                : >"$S/resources/network/${project}__default"
                : >"$S/resources/volume/${project}__data"
                [ "$(knob fail)" = up ] && exit 1
                ;;
            down) for k in container network volume; do [ "$(knob sticky)" = "$k" ] || rm -f "$S/resources/$k/${project}__"*; done ;;
            ps) for a in "$@"; do svc="$a"; done; echo "${project}__$svc" ;;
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

    public const string PAIRED_ENV = "DB_CONNECTION=pgsql\nDB_HOST=127.0.0.1\nDB_PORT=40022\nDB_DATABASE=postgres\nDB_USERNAME=postgres\nDB_PASSWORD=stub-paired\nDB_SSLMODE=disable\nDB_URL=\nSUPABASE_URL=http://127.0.0.1:40021\n";

    private const string PAIR = <<<'SH'
        #!/bin/sh
        S="$(cd "$(dirname "$0")/../.." && pwd -P)"
        echo "$*" >>"$S/pair-calls"
        knob() { cat "$S/knobs/$1" 2>/dev/null; }
        case "$1" in
            checkout)
                code="$(knob pair-checkout)"; code="${code:-78}"
                [ "$code" = 0 ] && echo "$S/alz-admin" && exit 0
                echo 'stub pair checkout refusal' >&2
                exit "$code"
                ;;
            env)
                code="$(knob pair-env-code)"
                [ -n "$code" ] && echo 'stub pair env refusal' >&2 && exit "$code"
                knob pair-env
                exit 0
                ;;
            status)
                code="$(knob pair-status)"; code="${code:-0}"
                [ "$code" = 0 ] && echo '{"stub": "status"}' && exit 0
                echo 'stub pair status refusal' >&2
                exit "$code"
                ;;
            run)
                echo "stub pair run $*"
                code="$(knob pair-run)"; exit "${code:-0}"
                ;;
        esac
        exit 64
        SH;

    private const string MAKE = <<<'SH'
        #!/bin/sh
        S="$(cd "$(dirname "$0")/.." && pwd -P)"
        echo "$*" >>"$S/make-calls"
        echo "stub make $*"
        code="$(cat "$S/knobs/make" 2>/dev/null)"; exit "${code:-0}"
        SH;

    private const string PNPM = <<<'SH'
        #!/bin/sh
        S="$(cd "$(dirname "$0")/.." && pwd -P)"
        echo "$*" >>"$S/pnpm-calls"
        case " $* " in *' dev '*) ;; *) exit 0 ;; esac
        env | sort >"$S/pnpm-env"
        echo "stub admin server on port $PORT"
        [ "$(cat "$S/knobs/admin-listen" 2>/dev/null)" = no ] && exec sleep 600
        exec perl -MIO::Socket::INET -e '
            $| = 1;
            my $s = IO::Socket::INET->new(LocalAddr => "127.0.0.1", LocalPort => $ENV{PORT}, Listen => 5, ReuseAddr => 1)
                or die "stub admin server cannot listen: $!\n";
            print "stub admin server listening\n";
            while (my $c = $s->accept) { close $c }'
        SH;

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

        foreach (['bin', 'knobs', ...\array_map(static fn(string $kind): string => "resources/{$kind}", self::KINDS)] as $dir) {
            \mkdir("{$this->root}/{$dir}", 0o700, true);
        }

        foreach (['docker' => self::DOCKER, 'curl' => self::CURL, 'php' => self::PHP, 'make' => self::MAKE, 'pnpm' => self::PNPM] as $name => $script) {
            WarmExecutables::link($script, "{$this->root}/bin/{$name}");
        }

        $this->useCheckout('repo');
        $this->knob('pair-env', self::PAIRED_ENV);
        \mkdir("{$this->root}/alz-admin/supabase", 0o700, true);
        $this->adminPort(self::freePort());
    }

    /**
     * Switches to a fresh checkout named $name beside the others, sharing their docker stub, so its images too.
     */
    public function useCheckout(string $name): void
    {
        $this->repo = "{$this->root}/{$name}";
        $this->script = "{$this->repo}/bin/stack";
        $this->project = "alz-dev-{$name}-" . \mb_substr(\hash('sha256', $this->repo), 0, 8);
        \mkdir($this->repo, 0o700, true);

        (new Process(['git', 'init', '-q'], $this->repo, GitHooksInstalledCheck::cleanGitEnv()))->mustRun();
        \mkdir("{$this->repo}/bin", 0o700, true);
        $stack = \dirname(__DIR__, 4) . '/bin/stack';
        WarmExecutables::link((string) \file_get_contents($stack), $this->script, (int) \fileperms($stack) & 0o777);

        foreach (['supabase-pair' => self::PAIR, 'worktree-db' => self::WORKTREE_DB] as $tool => $script) {
            WarmExecutables::link($script, "{$this->repo}/bin/{$tool}");
        }

        $this->write('vendor/autoload.php', "<?php\n");
        $this->write('database/baseline/versions.env', "SUPABASE_POSTGRES_VERSION=1.0.0\nSUPABASE_AUTH_VERSION=v1.0.0\nSUPABASE_REALTIME_VERSION=v1.0.0\n");
        $this->write('database/baseline/compose.yaml', "services: {}\n");
        $this->write('database/baseline/roles.sql', "-- stub\n");
        $this->write('database/baseline/realtime-migrate.sh', "exit 0\n");
        \file_put_contents("{$this->root}/resources/image/shared__{$this->pgsqlImage()}", '');
        $this->write('package-lock.json', '{"packages": {"node_modules/chokidar": {"version": "' . self::CHOKIDAR . '"}}}');
        $this->write('Dockerfile', "FROM stub AS runtime\n");
        $this->write('Dockerfile.local', "FROM \${RUNTIME_IMAGE}\n");
        $this->write('compose.local.paired.yaml', "services: {}\n");
    }

    /**
     * The baked Postgres tag bin/stack derives from this checkout's database/baseline inputs.
     */
    public function pgsqlImage(): string
    {
        $inputs = '';

        foreach (['versions.env', 'compose.yaml', 'roles.sql', 'realtime-migrate.sh'] as $file) {
            $inputs .= $this->read("database/baseline/{$file}");
        }

        return 'alz-dev-pgsql:' . \mb_substr(\hash('sha256', $inputs), 0, 16);
    }

    public static function freePort(): int
    {
        $server = \stream_socket_server('tcp://127.0.0.1:0');

        if (!\is_resource($server)) {
            throw new RuntimeException('cannot open a loopback socket');
        }

        $port = (int) \mb_substr((string) \stream_socket_get_name($server, false), \mb_strlen('127.0.0.1:'));
        \fclose($server);

        return $port;
    }

    public function adminPort(int|string $port): void
    {
        \file_put_contents("{$this->root}/alz-admin/supabase/.env", "SUPABASE_PROJECT_ID=stub\nALZ_WORKTREE_APP_PORT={$port}\n");
    }

    public function admin(): string
    {
        return "{$this->root}/alz-admin";
    }

    public function readAdminPort(): int
    {
        \preg_match('/^ALZ_WORKTREE_APP_PORT=(\d+)$/m', (string) \file_get_contents("{$this->root}/alz-admin/supabase/.env"), $match);

        return (int) ($match[1] ?? 0);
    }

    public function recordAdminServer(): Process
    {
        $server = new Process(['perl', '-MPOSIX', '-e', 'POSIX::setsid(); exec @ARGV', 'sleep', '600']);
        $server->start();
        $pid = (int) $server->getPid();
        $lstart = new Process(['ps', '-o', 'lstart=', '-p', (string) $pid], null, ['LC_ALL' => 'C']);
        $lstart->mustRun();
        $this->write('tmp/stack/admin.pid', "{$pid}\n" . \mb_rtrim($lstart->getOutput(), "\n") . "\n{$this->readAdminPort()}\n");

        return $server;
    }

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
        $record = "{$this->repo}/tmp/stack/admin.pid";
        $pid = \is_file($record) ? (int) \mb_strstr(\file_get_contents($record) . "\n", "\n", true) : 0;

        if ($pid > 0) {
            (new Process(['kill', '-KILL', '--', "-{$pid}"]))->run();
        }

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
        $process = $this->process($env, $arguments);
        $process->run();

        return $process;
    }

    /** @param array<string, string> $env */
    public function startStack(array $env, string ...$arguments): Process
    {
        $process = $this->process($env, $arguments);
        $process->start();

        return $process;
    }

    public static function accepts(int $port): bool
    {
        return (new Process(['bash', '-c', "exec 3<>/dev/tcp/127.0.0.1/{$port}"]))->run() === 0;
    }

    /**
     * @param array<string, string> $env
     * @param array<array-key, string> $arguments
     */
    private function process(array $env, array $arguments): Process
    {
        return new Process(
            [$this->script, ...\array_values($arguments)],
            $this->repo,
            [
                'PATH' => "{$this->root}/bin:" . \getenv('PATH'),
                'ALZ_STACK_PORT' => false,
                'ALZ_ADMIN' => false,
                'ALZ_STACK_ADMIN_WAIT' => false,
                ...GitHooksInstalledCheck::cleanGitEnv(),
                ...$env,
            ],
        );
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

    /**
     * @return list<string> the shared image tags present, sorted
     */
    public function sharedImages(): array
    {
        $tags = \array_map(static fn(string $file): string => \mb_substr(\basename($file), \mb_strlen('shared__')), \glob("{$this->root}/resources/image/shared__*") ?: []);
        \sort($tags);

        return $tags;
    }

    public function removeSharedImage(string $tag): void
    {
        (new Process(['rm', '-f', "{$this->root}/resources/image/shared__{$tag}"]))->mustRun();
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

    public function phpConfigCaches(): string
    {
        return \is_file("{$this->root}/php-config-cache") ? (string) \file_get_contents("{$this->root}/php-config-cache") : '';
    }

    public function composeStackEnv(): string
    {
        return \is_file("{$this->root}/compose-stack-env") ? (string) \file_get_contents("{$this->root}/compose-stack-env") : '';
    }

    public function pairCalls(): string
    {
        return \is_file("{$this->root}/pair-calls") ? (string) \file_get_contents("{$this->root}/pair-calls") : '';
    }

    public function makeCalls(): string
    {
        return \is_file("{$this->root}/make-calls") ? (string) \file_get_contents("{$this->root}/make-calls") : '';
    }

    public function pnpmCalls(): string
    {
        return \is_file("{$this->root}/pnpm-calls") ? (string) \file_get_contents("{$this->root}/pnpm-calls") : '';
    }

    public function adminEnv(): string
    {
        return \is_file("{$this->root}/pnpm-env") ? (string) \file_get_contents("{$this->root}/pnpm-env") : '';
    }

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
