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
use Symfony\Component\Yaml\Tag\TaggedValue;
use Symfony\Component\Yaml\Yaml;
use Tests\Unit\Static\Support\GitHooksInstalledCheck;
use Tests\Unit\Static\Support\StackStubRun;

#[CoversNothing]
#[Group('repo-static')]
final class StackScriptTest extends TestCase
{
    private StackStubRun $run;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->run = new StackStubRun();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->run->remove();

        parent::tearDown();
    }

    #[Test]
    public function up_builds_both_images_starts_app_and_worker_and_prints_the_port(): void
    {
        $up = $this->run->stack([], 'up');

        $this->assertSame(0, $up->getExitCode(), $up->getErrorOutput());
        $this->assertSame("project={$this->run->project}\nurl=http://127.0.0.1:5000\nport=5000\n", $up->getOutput());
        $this->assertStringStartsWith('alz-dev-repo-', $this->run->project);

        $calls = $this->run->calls();
        \preg_match('/^build --progress plain --target php-runtime --label alz\.dev\.shared=1 --label alz\.dev\.inputs=([0-9a-f]{16})[0-9a-f]{48} -t alz-dev-runtime:(\S+) /m', $calls, $build);
        $tag = $build[2] ?? 'no runtime build';
        $this->assertSame($build[1] ?? '', $tag, 'the shared tag is the inputs hash');
        $this->assertStringContainsString("--build-arg RUNTIME_IMAGE=alz-dev-runtime:{$tag} --build-arg CHOKIDAR_VERSION=" . StackStubRun::CHOKIDAR, $calls);
        $this->assertSame(["alz-dev-local:{$tag}", $this->run->pgsqlImage(), "alz-dev-runtime:{$tag}"], $this->run->sharedImages());
        $this->assertMatchesRegularExpression('/^compose -p ' . \preg_quote($this->run->project, '/') . ' .*--profile own-postgres .*up -d --wait --wait-timeout 900 app worker$/m', $calls);

        $env = $this->run->read('tmp/stack/compose.env');
        $this->assertStringContainsString("STACK_IMAGE=alz-dev-local:{$tag}\n", $env);
        $this->assertStringContainsString("STACK_PGSQL_IMAGE={$this->run->pgsqlImage()}\n", $env);
        $this->assertStringContainsString("STACK_PORT=\n", $env);
        $this->assertStringContainsString("SUPABASE_POSTGRES_VERSION=1.0.0\nSUPABASE_AUTH_VERSION=v1.0.0\nSUPABASE_REALTIME_VERSION=v1.0.0\n", $env);
        $this->assertMatchesRegularExpression('/^STACK_DB_PASSWORD=[0-9a-f]{48}$/m', $env);
        $this->assertSame('0777', \mb_substr(\sprintf('%o', \fileperms("{$this->run->repo}/storage/logs")), -4));
        $this->assertSame('0666', \mb_substr(\sprintf('%o', \fileperms("{$this->run->repo}/_ide_helper_models.php")), -4));
    }

    #[Test]
    public function up_ends_with_what_it_booted_and_the_next_commands_on_stderr(): void
    {
        $up = $this->run->stack([], 'up');

        $this->assertSame(0, $up->getExitCode(), $up->getErrorOutput());
        $summary = \mb_substr($up->getErrorOutput(), (int) \mb_strpos($up->getErrorOutput(), "bin/stack: {$this->run->project} up"));
        $this->assertStringStartsWith("bin/stack: {$this->run->project} up in own-Postgres mode, started all services\n", $summary);
        $this->assertStringContainsString('  app     http://127.0.0.1:5000   Octane;', $summary);
        $this->assertStringContainsString("  worker  Horizon, runs the queued jobs\n", $summary);
        $this->assertStringContainsString("  db      pgsql, its own Postgres seeded by dev:seed-fake\n", $summary);
        foreach (['curl GET /api/...', 'logs [<service>]', 'up   ', 'down   '] as $next) {
            $this->assertStringContainsString("\n  bin/stack {$next}", $summary);
        }

        $again = $this->run->stack([], 'up');

        $this->assertStringContainsString('up in own-Postgres mode, recreated app and worker only, database kept', $again->getErrorOutput());
    }

    #[Test]
    public function a_paired_up_names_the_relay_and_the_paired_stack_in_its_summary(): void
    {
        $this->run->pair();

        $up = $this->run->stack([], 'up');

        $this->assertSame(0, $up->getExitCode(), $up->getErrorOutput());
        $this->assertStringContainsString("bin/stack: {$this->run->project} up in paired-Supabase mode, started all services\n", $up->getErrorOutput());
        $this->assertStringContainsString("  db      relay to the paired stack at http://127.0.0.1:40021, migrated forward from the host, never seeded\n", $up->getErrorOutput());
    }

    #[Test]
    public function up_fills_only_the_keys_the_env_leaves_blank(): void
    {
        $this->run->write('.env', "APP_KEY=base64:kept\nSUPABASE_LOCAL_BYPASS_SECRET=\nEMAIL_PRIMARY=''\n");

        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());

        $fill = $this->run->read('tmp/stack/fill.env');
        $this->assertStringNotContainsString('APP_KEY', $fill);
        $this->assertMatchesRegularExpression("/^API_KEY_ENCRYPTION_SECRET='[0-9a-f]{64}'$/m", $fill);
        $this->assertMatchesRegularExpression("/^SUPABASE_LOCAL_BYPASS_SECRET='[0-9a-f]{48}'$/m", $fill);
        $this->assertStringContainsString("CUSTOMER_KEY_SECRET='stack-customer-key-secret'\n", $fill);
        $this->assertStringContainsString("EMAIL_PRIMARY='stack@example.invalid'\n", $fill);
        $this->assertStringContainsString("SUPABASE_LOCAL_TEST_EMAIL='dev@alzadmin.test'\n", $fill);
    }

    #[Test]
    public function up_fills_the_mfa_flag_off_when_the_env_does_not_set_it(): void
    {
        $this->run->write('.env', "APP_KEY=base64:kept\n");

        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());

        $this->assertMatchesRegularExpression('/^SUPABASE_REQUIRE_MFA=false$/m', $this->run->read('tmp/stack/fill.env'));
    }

    #[Test]
    public function up_leaves_the_mfa_flag_to_an_env_that_sets_it(): void
    {
        $this->run->write('.env', "APP_KEY=base64:kept\nSUPABASE_REQUIRE_MFA=true\n");

        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());

        $this->assertStringNotContainsString('SUPABASE_REQUIRE_MFA', $this->run->read('tmp/stack/fill.env'));
    }

    #[Test]
    public function up_on_a_running_stack_drops_the_mfa_fill_once_the_env_sets_the_flag(): void
    {
        $this->run->write('.env', "APP_KEY=base64:kept\n");
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());
        $this->run->write('.env', "APP_KEY=base64:kept\nSUPABASE_REQUIRE_MFA=true\n");

        $again = $this->run->stack([], 'up');

        $this->assertSame(0, $again->getExitCode(), $again->getErrorOutput());
        $fill = $this->run->read('tmp/stack/fill.env');
        $this->assertStringNotContainsString('SUPABASE_REQUIRE_MFA', $fill);
        $this->assertMatchesRegularExpression("/^API_KEY_ENCRYPTION_SECRET='[0-9a-f]{64}'$/m", $fill);
    }

    #[Test]
    public function up_on_a_running_stack_recreates_only_app_and_worker_and_keeps_its_env(): void
    {
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());
        $env = $this->run->read('tmp/stack/compose.env');
        $this->run->clearCalls();

        $again = $this->run->stack([], 'up');

        $this->assertSame(0, $again->getExitCode(), $again->getErrorOutput());
        $this->assertSame($env, $this->run->read('tmp/stack/compose.env'));
        $this->assertStringContainsString('up -d --wait --wait-timeout 900 --force-recreate --no-deps app worker', $this->run->calls());
        $this->assertStringNotContainsString('build ', $this->run->calls());
    }

    #[Test]
    public function up_on_a_stack_minted_before_a_pin_appends_only_that_pin(): void
    {
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());
        $older = \str_replace("SUPABASE_REALTIME_VERSION=v1.0.0\n", '', $this->run->read('tmp/stack/compose.env'));
        $this->run->write('tmp/stack/compose.env', $older);

        $again = $this->run->stack([], 'up');

        $this->assertSame(0, $again->getExitCode(), $again->getErrorOutput());
        $this->assertSame($older . "SUPABASE_REALTIME_VERSION=v1.0.0\n", $this->run->read('tmp/stack/compose.env'));
    }

    #[Test]
    public function up_with_a_free_fixed_port_publishes_it(): void
    {
        $port = $this->freePort();

        $this->assertSame(0, $this->run->stack(['ALZ_STACK_PORT' => (string) $port], 'up')->getExitCode());

        $this->assertStringContainsString("STACK_PORT={$port}\n", $this->run->read('tmp/stack/compose.env'));
    }

    #[Test]
    public function up_refuses_a_fixed_port_another_process_holds_and_names_it(): void
    {
        $server = \stream_socket_server('tcp://127.0.0.1:0');
        $this->assertIsResource($server);
        $port = (int) \mb_substr((string) \stream_socket_get_name($server, false), \mb_strlen('127.0.0.1:'));

        $up = $this->run->stack(['ALZ_STACK_PORT' => (string) $port], 'up');
        \fclose($server);

        $this->assertRefusedBeforeBuild($up, 75, "port {$port} (ALZ_STACK_PORT) is held by another process");
    }

    #[Test]
    public function up_refuses_a_fixed_port_that_is_not_a_port_number(): void
    {
        $this->assertRefusedBeforeBuild($this->run->stack(['ALZ_STACK_PORT' => '70000'], 'up'), 64, 'ALZ_STACK_PORT is not a port number: 70000');
    }

    #[Test]
    public function up_refuses_an_unreachable_docker_daemon(): void
    {
        $this->run->knob('fail', 'info');

        $this->assertRefusedBeforeBuild($this->run->stack([], 'up'), 75, 'docker daemon not reachable');
    }

    #[Test]
    public function up_refuses_a_worktree_without_vendor(): void
    {
        $this->run->write('vendor/autoload.php', null);

        $this->assertRefusedBeforeBuild($this->run->stack([], 'up'), 75, 'run make install first');
    }

    #[Test]
    public function up_refuses_env_keys_compose_would_interpolate_and_never_prints_their_values(): void
    {
        $this->run->write('.env', "FAKE_SECRET=ab\$cd\nFINE=1\nQUOTED='x\$y'\n");

        $up = $this->run->stack([], 'up');

        $this->assertRefusedBeforeBuild($up, 75, 'single-quote these keys in .env');
        $this->assertStringContainsString('FAKE_SECRET', $up->getErrorOutput());
        $this->assertStringNotContainsString('ab$cd', $up->getErrorOutput());
        $this->assertStringNotContainsString('QUOTED', $up->getErrorOutput());
    }

    #[Test]
    public function up_refuses_containers_without_the_generated_env(): void
    {
        $this->run->addResource('container', $this->run->project, 'app');

        $this->assertRefusedBeforeBuild($this->run->stack([], 'up'), 75, 'run bin/stack down first');
    }

    #[Test]
    public function up_refuses_an_unknown_argument(): void
    {
        $this->assertRefusedBeforeBuild($this->run->stack([], 'up', '--nope'), 64, 'up: unknown argument: --nope');
    }

    #[Test]
    public function up_reports_a_failed_image_build_with_its_log(): void
    {
        $this->run->knob('fail', 'build-local');

        $up = $this->run->stack([], 'up');

        $this->assertSame(1, $up->getExitCode());
        $this->assertStringContainsString('stub local build error', $up->getErrorOutput());
        $this->assertStringContainsString('the local image build failed: tmp/stack/build-local.log', $up->getErrorOutput());
    }

    #[Test]
    public function up_on_a_stack_whose_seed_failed_refuses_to_recreate_app_and_worker(): void
    {
        $this->run->knob('wait-seed', '1');
        $this->run->knob('state-seed', 'exited 1 ');
        $this->assertSame(1, $this->run->stack([], 'up')->getExitCode());
        $this->run->clearCalls();

        $again = $this->run->stack([], 'up');

        $this->assertSame(75, $again->getExitCode());
        $this->assertStringContainsString('did not complete; run bin/stack down, then bin/stack up', $again->getErrorOutput());
        $this->assertStringNotContainsString('--force-recreate', $this->run->calls());
    }

    #[Test]
    public function up_on_a_running_stack_still_refuses_env_keys_compose_would_interpolate(): void
    {
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());
        $this->run->write('.env', "FAKE_SECRET=ab\$cd\n");
        $this->run->clearCalls();

        $again = $this->run->stack([], 'up');

        $this->assertSame(75, $again->getExitCode());
        $this->assertStringContainsString('single-quote these keys in .env', $again->getErrorOutput());
        $this->assertStringNotContainsString('--force-recreate', $this->run->calls());
    }

    #[Test]
    public function up_names_the_first_service_that_did_not_start(): void
    {
        $this->run->knob('fail', 'up');
        $this->run->knob('state-seed', 'exited 1 ');

        $up = $this->run->stack([], 'up');

        $this->assertSame(1, $up->getExitCode());
        $this->assertStringContainsString('seed did not start', $up->getErrorOutput());
        $this->assertStringContainsString('stub log of --no-color --tail 40 seed', $up->getErrorOutput());
    }

    #[Test]
    public function up_boots_app_and_worker_while_the_seed_runs_then_waits_for_the_seed(): void
    {
        $up = $this->run->stack([], 'up');

        $this->assertSame(0, $up->getExitCode(), $up->getErrorOutput());
        $this->assertMatchesRegularExpression(
            '/^compose [^\n]* up -d seed\n(?:[^\n]*\n)*compose [^\n]* up -d --wait --wait-timeout 900 app worker\n(?:[^\n]*\n)*wait \S+__seed$/m',
            $this->run->calls(),
        );
    }

    #[Test]
    public function up_fails_and_names_the_seed_when_it_exits_non_zero_after_app_and_worker_came_up(): void
    {
        $this->run->knob('wait-seed', '1');
        $this->run->knob('state-seed', 'exited 1 ');

        $up = $this->run->stack([], 'up');

        $this->assertSame(1, $up->getExitCode());
        $this->assertStringContainsString('seed did not start', $up->getErrorOutput());
        $this->assertStringContainsString('stub log of --no-color --tail 40 seed', $up->getErrorOutput());
    }

    #[Test]
    public function down_removes_every_resource_of_its_project_but_its_images_and_no_other(): void
    {
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());
        $images = $this->run->sharedImages();
        $this->run->addResource('container', $this->run->project, 'orphan');
        $this->run->addResource('container', 'alz-dev-other-12345678', 'app');
        $this->run->clearCalls();

        $down = $this->run->stack([], 'down');

        $this->assertSame(0, $down->getExitCode(), $down->getErrorOutput());
        $this->assertSame("down ok project={$this->run->project}\n", $down->getOutput());
        $this->assertSame([], $this->run->resources($this->run->project));
        $this->assertCount(3, $images);
        $this->assertSame($images, $this->run->sharedImages());
        $this->assertSame(['container/alz-dev-other-12345678__app'], $this->run->resources('alz-dev-other-12345678'));
        $this->assertDirectoryDoesNotExist("{$this->run->repo}/tmp/stack");
        $this->assertStringContainsString('down -v --remove-orphans', $this->run->calls());
        $this->assertStringNotContainsString('image ', $this->run->calls(), 'neither removes nor residue-checks the kept images');
    }

    #[Test]
    public function down_with_images_also_removes_the_images_and_checks_their_residue(): void
    {
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());
        $this->run->clearCalls();

        $down = $this->run->stack([], 'down', '--images');

        $this->assertSame(0, $down->getExitCode(), $down->getErrorOutput());
        $this->assertSame([], $this->run->resources($this->run->project));
        $this->assertSame([], $this->run->sharedImages());
        $this->assertMatchesRegularExpression('/^image rm alz-dev-local:\S+\nimage rm alz-dev-runtime:\S+$/m', $this->run->calls(), 'by tag, without -f');
        $this->assertSame(2, \mb_substr_count($this->run->calls(), "image ls -q --filter label=com.docker.compose.project={$this->run->project}"), 'the legacy sweep and the residue check');
    }

    #[Test]
    public function down_with_images_also_removes_the_paired_relay_image(): void
    {
        $this->run->pair();
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());
        $relay = \preg_match('/^STACK_RELAY_IMAGE=(alz-dev-relay:[0-9a-f]{16})$/m', $this->run->read('tmp/stack/compose.env'), $match) === 1 ? $match[1] : 'no relay image';
        $this->assertContains($relay, $this->run->sharedImages());

        $down = $this->run->stack([], 'down', '--images');

        $this->assertSame(0, $down->getExitCode(), $down->getErrorOutput());
        $this->assertSame([], $this->run->sharedImages());
    }

    #[Test]
    public function down_with_images_keeps_a_shared_image_another_worktree_still_uses_and_its_runtime_parent(): void
    {
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());
        [$local, , $runtime] = $this->run->sharedImages();
        $this->run->knob('image-in-use', $local);
        $this->run->clearCalls();

        $down = $this->run->stack([], 'down', '--images');

        $this->assertSame(0, $down->getExitCode(), $down->getErrorOutput());
        $this->assertStringContainsString("kept the shared image {$local}, which another worktree's stack still uses", $down->getErrorOutput());
        $this->assertSame([$local, $runtime], $this->run->sharedImages(), 'the unused baked Postgres goes');
        $this->assertStringNotContainsString("image rm {$runtime}", $this->run->calls());
    }

    #[Test]
    public function down_with_images_fails_when_a_project_labelled_image_survives(): void
    {
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());
        $this->run->addResource('image', $this->run->project, 'legacy');
        $this->run->knob('sticky', 'image');

        $this->assertRefusal($this->run->stack([], 'down', '--images'), 1, "down left image ls residue: {$this->run->project}__legacy");
    }

    #[Test]
    public function a_second_worktree_reuses_the_images_the_first_built(): void
    {
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());
        $images = $this->run->sharedImages();
        $first = $this->run->project;
        $this->run->useCheckout('sibling');
        $this->run->clearCalls();

        $up = $this->run->stack([], 'up');

        $this->assertSame(0, $up->getExitCode(), $up->getErrorOutput());
        $this->assertNotSame($first, $this->run->project);
        $this->assertStringNotContainsString("\nbuild ", "\n" . $this->run->calls());
        $this->assertStringContainsString('skipping the image builds', $up->getErrorOutput());
        $this->assertSame($images, $this->run->sharedImages());
        $this->assertStringContainsString("STACK_IMAGE={$images[0]}\n", $this->run->read('tmp/stack/compose.env'));
    }

    #[Test]
    public function down_refuses_an_unknown_argument(): void
    {
        $this->assertRefusal($this->run->stack([], 'down', 'app'), 64, 'down: unknown argument: app');
    }

    /** @return iterable<string, array{string, int}> */
    public static function buildSkipCases(): iterable
    {
        yield 'nothing changed' => ['none', 0];
        yield 'a tracked PHP file under app/ edited' => ['app', 0];
        yield 'Dockerfile edited' => ['Dockerfile', 2];
        yield 'Dockerfile.local edited' => ['Dockerfile.local', 2];
        yield 'a different chokidar version locked' => ['chokidar', 2];
        yield 'the down was down --images' => ['images', 2];
    }

    #[Test]
    #[DataProvider('buildSkipCases')]
    public function an_up_after_a_down_rebuilds_only_when_an_image_input_changed(string $change, int $builds): void
    {
        $this->run->write('app/Kept.php', "<?php\n");
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());
        $this->assertSame(0, $this->run->stack([], 'down', ...($change === 'images' ? ['--images'] : []))->getExitCode());

        match ($change) {
            'app' => $this->run->write('app/Kept.php', "<?php\n// edited\n"),
            'Dockerfile', 'Dockerfile.local' => $this->run->write($change, $this->run->read($change) . "# edited\n"),
            'chokidar' => $this->run->write('package-lock.json', '{"packages": {"node_modules/chokidar": {"version": "9.9.9"}}}'),
            default => null,
        };
        $this->run->clearCalls();

        $up = $this->run->stack([], 'up');

        $this->assertSame(0, $up->getExitCode(), $up->getErrorOutput());
        $buildCalls = \array_filter(\explode("\n", $this->run->calls()), static fn(string $call): bool => \str_starts_with($call, 'build '));
        $this->assertCount($builds, $buildCalls);

        $this->assertStringNotContainsString('image rm', $this->run->calls());

        if ($builds === 0) {
            $this->assertStringContainsString('skipping the image builds', $up->getErrorOutput());
        }
    }

    #[Test]
    public function port_prints_the_published_host_port(): void
    {
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());

        $port = $this->run->stack([], 'port');

        $this->assertSame(0, $port->getExitCode());
        $this->assertSame("5000\n", $port->getOutput());
    }

    #[Test]
    public function port_refuses_a_stack_that_is_not_up(): void
    {
        $this->assertRefusal($this->run->stack([], 'port'), 1, 'the stack is not up');
    }

    #[Test]
    public function logs_follows_the_app_by_default_or_the_named_service(): void
    {
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());

        $this->assertSame("stub log of -f app\n", $this->run->stack([], 'logs')->getOutput());
        $this->assertSame("stub log of -f worker\n", $this->run->stack([], 'logs', 'worker')->getOutput());
    }

    #[Test]
    public function logs_refuses_an_unknown_service(): void
    {
        $this->assertRefusal($this->run->stack([], 'logs', 'nginx'), 64, 'unknown service: nginx');
    }

    #[Test]
    public function logs_refuses_a_stack_that_is_not_up(): void
    {
        $this->assertRefusal($this->run->stack([], 'logs'), 1, 'the stack is not up');
    }

    #[Test]
    public function curl_sends_the_bypass_request_inside_the_app_container(): void
    {
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());

        $curl = $this->run->stack([], 'curl', 'GET', '/api/products?page[size]=1');

        $this->assertSame(0, $curl->getExitCode(), $curl->getErrorOutput());
        $this->assertSame("stub body\nstatus=200\n", $curl->getOutput());
        $this->assertStringContainsString('compose -p ' . $this->run->project, $this->run->calls());
        $this->assertStringContainsString(' exec -T app sh -c ', $this->run->calls());
        $this->assertSame(
            ['-sS', '--globoff', '-X', 'GET', '-H', 'Accept: application/json', '-H', 'X-Local-Bypass: stub-secret', '-w', '\nstatus=%{http_code}\n', 'http://127.0.0.1:8000/api/products?page[size]=1'],
            $this->run->curlArgv(),
        );
    }

    #[Test]
    public function curl_sends_a_piped_body_as_json(): void
    {
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());

        $process = new Process(
            [$this->run->script, 'curl', 'POST', '/api/thing'],
            $this->run->repo,
            ['PATH' => "{$this->run->root}/bin:" . \getenv('PATH'), 'ALZ_STACK_PORT' => false, ...GitHooksInstalledCheck::cleanGitEnv()],
            '{"a":1}',
        );
        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertSame('{"a":1}', $this->run->curlStdin());
        $this->assertSame(['-H', 'Content-Type: application/json', '--data-binary', '@-', '-sS'], \array_slice($this->run->curlArgv(), 0, 5));
    }

    #[Test]
    public function curl_refuses_a_lowercase_method(): void
    {
        $this->assertRefusal($this->run->stack([], 'curl', 'get', '/up'), 64, 'bad method: get');
    }

    #[Test]
    public function curl_refuses_a_path_without_a_leading_slash(): void
    {
        $this->assertRefusal($this->run->stack([], 'curl', 'GET', 'http://example.invalid/'), 64, 'path must start with /');
    }

    #[Test]
    public function curl_refuses_a_stack_that_is_not_up(): void
    {
        $this->assertRefusal($this->run->stack([], 'curl', 'GET', '/up'), 1, 'the stack is not up');
    }

    #[Test]
    public function it_refuses_an_unknown_command_or_none(): void
    {
        $this->assertRefusal($this->run->stack([], 'serve'), 64, 'unknown command: serve');
        $this->assertRefusal($this->run->stack([]), 64, 'Usage: bin/stack <command>');
    }

    #[Test]
    public function help_prints_the_usage(): void
    {
        $help = $this->run->stack([], 'help');
        $this->assertRefusal($help, 64, 'curl <METHOD> <path>');
        $usage = $help->getErrorOutput();

        foreach (['--admin', '--env', '--admin-env', 'down --images'] as $flag) {
            $this->assertMatchesRegularExpression('/^.*' . \preg_quote($flag, '/') . '.*$/m', $usage, "bin/stack help names {$flag}");
        }

        $make = new Process(['make', '--no-print-directory', '-C', \dirname(__DIR__, 3), 'help']);
        $this->assertSame(0, $make->run(), $make->getErrorOutput());
        $makeHelp = $make->getOutput();
        $this->assertStringContainsString('serve-admin', $makeHelp);

        foreach (['bin/stack help' => $usage, 'make help' => $makeHelp] as $source => $text) {
            $this->assertStringNotContainsString('ALZ_STACK_PORT=8000', $text, "{$source} never pins port 8000");
        }

        $this->assertMatchesRegularExpression('/^  down \[--images\] [^\n]*\n[^\n]*keeping the built images/m', $usage);
        $this->assertMatchesRegularExpression('/^\s+stack-down\s.*keeps images/m', $makeHelp);

        foreach (['bin/stack down' => '/^  down .*$/m', 'make stack-down' => '/^\s+stack-down\s.*$/m'] as $source => $line) {
            \preg_match($line, $source === 'bin/stack down' ? $usage : $makeHelp, $match);
            $this->assertDoesNotMatchRegularExpression('/remove[sd]?[^;]*\bimages\b/', $match[0] ?? '', "{$source}'s usage line never says images go by default");
        }
    }

    #[Test]
    public function it_refuses_a_cwd_outside_a_git_work_tree(): void
    {
        $process = new Process(
            [\dirname(__DIR__, 3) . '/bin/stack', 'up'],
            $this->run->root,
            [
                'PATH' => "{$this->run->root}/bin:" . \getenv('PATH'),
                'GIT_CEILING_DIRECTORIES' => \dirname($this->run->root),
                ...GitHooksInstalledCheck::cleanGitEnv(),
            ],
        );
        $process->run();

        $this->assertRefusal($process, 64, 'run from inside the worktree (cwd is not a git work tree)');
    }

    #[Test]
    public function down_refuses_a_cwd_in_another_git_work_tree_without_calling_docker(): void
    {
        $other = "{$this->run->root}/other";
        \mkdir($other, 0o700);
        (new Process(['git', 'init', '-q'], $other, GitHooksInstalledCheck::cleanGitEnv()))->mustRun();

        $down = new Process(
            [$this->run->script, 'down'],
            $other,
            ['PATH' => "{$this->run->root}/bin:" . \getenv('PATH'), ...GitHooksInstalledCheck::cleanGitEnv()],
        );
        $down->run();

        $this->assertRefusal($down, 64, "run from inside the worktree that holds this script (script: {$this->run->script}, cwd work tree: {$other})");
        $this->assertSame('', $this->run->calls());
    }

    #[Test]
    public function a_cwd_below_its_own_work_tree_root_resolves_the_same_project_name(): void
    {
        $subdirectory = "{$this->run->repo}/storage/logs";
        \mkdir($subdirectory, 0o700, true);

        $down = new Process(
            ['../../bin/stack', 'down'],
            $subdirectory,
            ['PATH' => "{$this->run->root}/bin:" . \getenv('PATH'), ...GitHooksInstalledCheck::cleanGitEnv()],
        );
        $down->run();

        $this->assertSame(0, $down->getExitCode(), $down->getErrorOutput());
        $this->assertSame("down ok project={$this->run->project}\n", $down->getOutput());
    }

    #[Test]
    public function up_refuses_a_host_without_docker(): void
    {
        $this->assertRefusedBeforeBuild($this->run->stack(['PATH' => $this->run->pathWithout('docker')], 'up'), 75, 'docker not found');
    }

    #[Test]
    public function up_refuses_a_host_without_jq(): void
    {
        $this->assertRefusedBeforeBuild($this->run->stack(['PATH' => $this->run->pathWithout('jq')], 'up'), 75, 'up needs jq');
    }

    #[Test]
    public function up_refuses_a_lock_file_without_chokidar(): void
    {
        $this->run->write('package-lock.json', '{"packages": {}}');

        $this->assertRefusedBeforeBuild($this->run->stack([], 'up'), 1, 'package-lock.json locks no chokidar version');
    }

    #[Test]
    public function up_refuses_a_pin_file_without_the_supabase_versions(): void
    {
        $this->run->write('database/baseline/versions.env', "OTHER=1\n");

        $this->assertRefusedBeforeBuild($this->run->stack([], 'up'), 1, 'versions.env lacks the Supabase pins');
    }

    #[Test]
    public function up_refuses_an_unreadable_env(): void
    {
        if (\posix_geteuid() === 0) {
            self::markTestSkipped('root reads a chmod 000 file, so no env is unreadable to it');
        }

        $this->run->write('.env', "A=1\n");
        \chmod("{$this->run->repo}/.env", 0o000);

        $this->assertRefusedBeforeBuild($this->run->stack([], 'up'), 75, 'cannot read');
    }

    #[Test]
    public function up_refuses_a_stack_that_publishes_no_port(): void
    {
        $this->run->knob('fail', 'port');

        $this->assertRefusal($this->run->stack([], 'up'), 1, 'the app publishes no host port');
    }

    #[Test]
    public function down_fails_when_a_resource_survives(): void
    {
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());
        $this->run->knob('sticky', 'volume');

        $down = $this->run->stack([], 'down');

        $this->assertRefusal($down, 1, "down left volume ls residue: {$this->run->project}__data");
    }

    #[Test]
    public function port_refuses_arguments(): void
    {
        $this->assertRefusal($this->run->stack([], 'port', 'app'), 64, 'port takes no arguments');
    }

    #[Test]
    public function port_refuses_a_stack_that_publishes_no_port(): void
    {
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());
        $this->run->knob('fail', 'port');

        $this->assertRefusal($this->run->stack([], 'port'), 1, 'the app publishes no host port');
    }

    #[Test]
    public function logs_refuses_more_than_one_service(): void
    {
        $this->assertRefusal($this->run->stack([], 'logs', 'app', 'worker'), 64, 'logs takes at most one service');
    }

    #[Test]
    public function curl_refuses_the_wrong_argument_count(): void
    {
        $this->assertRefusal($this->run->stack([], 'curl', 'GET'), 64, 'curl wants <METHOD> <path>');
    }

    #[Test]
    public function the_local_image_builds_from_the_code_free_php_runtime_target(): void
    {
        $root = \dirname(__DIR__, 3);
        $dockerfile = (string) \file_get_contents("{$root}/Dockerfile.local");

        $this->assertMatchesRegularExpression('/^FROM \$\{RUNTIME_IMAGE\}$/m', $dockerfile);
        $stages = \preg_split('/^(?=FROM )/m', (string) \file_get_contents("{$root}/Dockerfile")) ?: [];
        $phpRuntime = \array_values(\array_filter($stages, static fn(string $stage): bool => \preg_match('/^FROM [^\n]+ AS php-runtime$/m', $stage) === 1));
        $this->assertCount(1, $phpRuntime);
        $this->assertDoesNotMatchRegularExpression('/^COPY (?!--from=)/m', $phpRuntime[0], 'no context copy, so worktree code never reaches the shared image');
    }

    #[Test]
    public function a_paired_up_layers_the_paired_override_migrates_from_the_host_and_writes_the_paired_keys(): void
    {
        $this->run->pair();
        $this->run->write('tmp/stack-paired-uncached-config.php', "<?php return [];\n");

        $up = $this->run->stack([], 'up');

        $this->assertSame(0, $up->getExitCode(), $up->getErrorOutput());
        $this->assertSame("project={$this->run->project}\nurl=http://127.0.0.1:5000\nport=5000\n", $up->getOutput());
        $this->assertMatchesRegularExpression('#\A(\S+/tmp/stack-paired-uncached-config\.php absent\n){2}\z#', $this->run->phpConfigCaches());
        $calls = $this->run->calls();
        $this->assertMatchesRegularExpression('/^compose -p \S+ .*-f \S+\/compose\.local\.yaml -f \S+\/compose\.local\.paired\.yaml .*up -d --wait --wait-timeout 900 app worker$/m', $calls);
        $this->assertStringNotContainsString('--profile own-postgres', $calls);
        $this->assertStringContainsString('exec -T app php artisan db:ping', $calls);
        $this->assertStringContainsString('port relay 8000', $calls);
        $this->assertContains("container/{$this->run->project}__relay", $this->run->resources($this->run->project));
        $this->assertNotContains("container/{$this->run->project}__seed", $this->run->resources($this->run->project));
        $this->assertSame("checkout\nenv --stack\n", $this->run->pairCalls());
        $paired = 'DB_HOST=127.0.0.1 DB_PORT=40022 DB_URL= DB_PASSWORD=set';
        $this->assertSame("-r | {$paired}\nartisan migrate --force --no-interaction | {$paired}\n", $this->run->phpCalls());

        $env = $this->run->read('tmp/stack/compose.env');
        $this->assertStringContainsString(
            "STACK_PAIRED_SUPABASE_URL=http://127.0.0.1:40021\nSTACK_PAIRED_API_PORT=40021\nSTACK_PAIRED_DB_PORT=40022\n"
            . "STACK_PAIRED_DB_DATABASE=postgres\nSTACK_PAIRED_DB_USERNAME=postgres\nSTACK_PAIRED_DB_PASSWORD=stub-paired\n"
            . "STACK_PAIRED_SHOPWIRED_SALE_CATEGORY_ID=2000000001\n",
            $env,
        );
        $this->assertMatchesRegularExpression('/^STACK_RELAY_IMAGE=alz-dev-relay:[0-9a-f]{16}$/m', $env);
        $this->assertStringNotContainsString('5432', $env);
    }

    #[Test]
    public function a_paired_up_takes_the_sale_category_from_the_env(): void
    {
        $this->run->pair();
        $this->run->write('.env', "SHOPWIRED_SALE_CATEGORY_ID=123\n");

        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());

        $this->assertStringContainsString("STACK_PAIRED_SHOPWIRED_SALE_CATEGORY_ID=123\n", $this->run->read('tmp/stack/compose.env'));
    }

    #[Test]
    public function every_compose_call_runs_without_the_callers_stack_keys(): void
    {
        $this->run->pair();

        $up = $this->run->stack(['STACK_PAIRED_DB_PORT' => '54322', 'STACK_PROJECT' => 'not-this-stack'], 'up');

        $this->assertSame(0, $up->getExitCode(), $up->getErrorOutput());
        $this->assertStringContainsString('compose ', $this->run->calls());
        $this->assertSame('', $this->run->composeStackEnv());
    }

    #[Test]
    public function a_paired_re_up_with_unchanged_keys_recreates_only_app_and_worker_and_migrates_again(): void
    {
        $this->run->pair();
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());
        $this->run->clearCalls();

        $again = $this->run->stack([], 'up');

        $this->assertSame(0, $again->getExitCode(), $again->getErrorOutput());
        $this->assertMatchesRegularExpression('/^compose .*paired\.yaml .*up -d --wait --wait-timeout 900 --force-recreate --no-deps app worker$/m', $this->run->calls());
        $this->assertStringNotContainsString('relay app worker', $this->run->calls());
        $this->assertStringContainsString('exec -T app php artisan db:ping', $this->run->calls());
        $this->assertSame(2, \mb_substr_count($this->run->phpCalls(), 'artisan migrate --force'));
    }

    #[Test]
    public function a_paired_re_up_follows_moved_ports_rewriting_only_the_paired_keys_and_recreating_the_relay(): void
    {
        $this->run->pair();
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());
        $before = $this->run->read('tmp/stack/compose.env');
        $fill = $this->run->read('tmp/stack/fill.env');
        $this->run->knob('pair-env', \str_replace(['40021', '40022'], ['40031', '40032'], StackStubRun::PAIRED_ENV));
        $this->run->clearCalls();

        $again = $this->run->stack([], 'up');

        $this->assertSame(0, $again->getExitCode(), $again->getErrorOutput());
        $this->assertMatchesRegularExpression('/^compose .*paired\.yaml .*up -d --wait --wait-timeout 900 --force-recreate --no-deps relay app worker$/m', $this->run->calls());
        $after = $this->run->read('tmp/stack/compose.env');
        $this->assertSame(\str_replace(['40021', '40022'], ['40031', '40032'], $before), $after);
        $this->assertStringContainsString("STACK_PAIRED_API_PORT=40031\nSTACK_PAIRED_DB_PORT=40032\n", $after);
        $this->assertSame($fill, $this->run->read('tmp/stack/fill.env'));
        $this->assertSame('0600', \mb_substr(\sprintf('%o', \fileperms("{$this->run->repo}/tmp/stack/compose.env")), -4));
    }

    #[Test]
    public function up_refuses_a_mode_other_than_the_running_one_and_names_stack_down(): void
    {
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());
        $this->run->pair();

        $this->assertRefusal($this->run->stack([], 'up'), 75, 'is up in own-Postgres mode; run make stack-down before an up in paired-Supabase mode');

        $this->assertSame(0, $this->run->stack([], 'down')->getExitCode());
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());
        $this->run->knob('pair-checkout', '78');

        $this->assertRefusal($this->run->stack([], 'up'), 75, 'is up in paired-Supabase mode; run make stack-down before an up in own-Postgres mode');
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function upArguments(): iterable
    {
        yield 'the removed shared flag' => [['--shared-supabase']];
        yield 'any other' => [['--paired']];
    }

    /**
     * @param list<string> $arguments
     */
    #[Test]
    #[DataProvider('upArguments')]
    public function up_takes_no_arguments(array $arguments): void
    {
        $this->assertRefusedBeforeBuild($this->run->stack([], 'up', ...$arguments), 64, "up: unknown argument: {$arguments[0]}");
        $this->assertSame('', $this->run->pairCalls());
    }

    /** @return iterable<string, array{list<string>, string, string}> */
    public static function upRefusals(): iterable
    {
        yield 'up --admin in an unpaired worktree' => [['--admin'], 'unpaired', 'make pair'];
        yield 'up --admin in the main checkout' => [['--admin'], 'main', 'worktree'];
        yield 'an owned --env key' => [['--env', 'DB_HOST=x'], 'paired', 'DB_HOST'];
        yield 'admin-env PORT' => [['--admin', '--admin-env', 'PORT=1'], 'paired', 'PORT'];
        yield 'admin-env CORE_API_URL' => [['--admin', '--admin-env', 'CORE_API_URL=x'], 'paired', 'CORE_API_URL'];
        yield 'admin-env AUTH_HOOK_SECRET' => [['--admin', '--admin-env', 'AUTH_HOOK_SECRET=x'], 'paired', 'AUTH_HOOK_SECRET'];
        yield 'an --env pair without =' => [['--env', 'NOEQUALS'], 'paired', 'KEY=VALUE'];
        yield 'an --env value with a backslash' => [['--env', 'FOO=a\b'], 'paired', 'FOO'];
        yield '--admin-env without --admin' => [['--admin-env', 'X=1'], 'paired', '--admin'];
        yield 'the admin port held' => [['--admin'], 'admin-port-held', '<admin port>'];
        yield 'ALZ_STACK_PORT on the admin port' => [['--admin'], 'stack-port-is-admin-port', 'ALZ_STACK_PORT'];
        yield 'a bad ALZ_STACK_ADMIN_WAIT' => [['--admin'], 'bad-wait', 'ALZ_STACK_ADMIN_WAIT'];
        yield 'the worktree own Postgres exists' => [['--admin'], 'own-pgsql', 'pgsql'];
        yield 'a plain up while the admin server runs' => [[], 'admin-runs', 'up --admin'];
    }

    /**
     * @param list<string> $arguments
     */
    #[Test]
    #[DataProvider('upRefusals')]
    public function up_refuses_before_it_builds_starts_or_touches_the_paired_stack(array $arguments, string $state, string $message): void
    {
        $env = [];
        $server = null;
        $admin = null;

        match ($state) {
            'unpaired' => null,
            'main' => $this->run->knob('is-worktree', '0'),
            'own-pgsql' => $this->assertSame(0, $this->run->stack([], 'db-up')->getExitCode()),
            default => null,
        };

        if ($state !== 'unpaired') {
            $this->run->pair();
        }

        if ($state === 'admin-port-held') {
            $server = \stream_socket_server('tcp://127.0.0.1:0');
            $this->assertIsResource($server);
            $this->run->adminPort((int) \mb_substr((string) \stream_socket_get_name($server, false), \mb_strlen('127.0.0.1:')));
        }

        $port = (string) $this->run->readAdminPort();
        $env = match ($state) {
            'stack-port-is-admin-port' => ['ALZ_STACK_PORT' => $port],
            'bad-wait' => ['ALZ_STACK_ADMIN_WAIT' => 'x'],
            default => $env,
        };

        if ($state === 'admin-runs') {
            $admin = $this->run->recordAdminServer();
        }

        $this->run->clearCalls();
        $pairCalls = $this->run->pairCalls();

        $up = $this->run->stack($env, 'up', ...$arguments);

        if ($server !== null) {
            \fclose($server);
        }

        $admin?->stop(0);
        $this->assertNotSame(0, $up->getExitCode(), $up->getErrorOutput());
        $this->assertStringContainsString(\str_replace('<admin port>', $port, $message), $up->getErrorOutput());
        $this->assertSame('', $up->getOutput());
        $this->assertDoesNotMatchRegularExpression('/^(build|run) |^compose .* up /m', $this->run->calls());
        $this->assertSame('', $this->run->makeCalls());
        $this->assertDoesNotMatchRegularExpression('/^run /m', \mb_substr($this->run->pairCalls(), \mb_strlen($pairCalls)));
    }

    #[Test]
    public function every_env_key_the_stack_owns_is_refused_and_the_list_matches_the_compose_files(): void
    {
        $root = \dirname(__DIR__, 3);
        $this->assertSame(1, \preg_match("/^OWNED_KEYS='([^']*)'/m", (string) \file_get_contents("{$root}/bin/stack"), $match));
        $listed = \preg_split('/\s+/', \mb_trim($match[1])) ?: [];
        $keys = [];

        foreach (['compose.local.yaml', 'compose.local.paired.yaml'] as $file) {
            $compose = Yaml::parseFile("{$root}/{$file}", Yaml::PARSE_CUSTOM_TAGS);
            $this->assertIsArray($compose);
            $keys = [...$keys, ...\array_keys($compose['services']['app']['environment'])];
        }

        $keys = \array_values(\array_unique($keys));
        \sort($keys);
        \sort($listed);
        $this->assertSame($keys, $listed);
    }

    #[Test]
    public function up_writes_the_env_values_last_and_a_re_up_replaces_them(): void
    {
        $up = $this->run->stack([], 'up', '--env', 'QUICKBOOKS_BACKFILL_FLOOR_DATE=2026-10-01', '--env', 'SPACED=a b$c');

        $this->assertSame(0, $up->getExitCode(), $up->getErrorOutput());
        $this->assertSame("QUICKBOOKS_BACKFILL_FLOOR_DATE='2026-10-01'\nSPACED='a b\$c'\n", $this->run->read('tmp/stack/run.env'));
        $this->assertSame('0600', \mb_substr(\sprintf('%o', \fileperms("{$this->run->repo}/tmp/stack/run.env")), -4));
        $this->assertStringContainsString("STACK_RUN_ENV={$this->run->repo}/tmp/stack/run.env\n", $this->run->read('tmp/stack/compose.env'));

        $again = $this->run->stack([], 'up', '--env', 'OTHER=1');

        $this->assertSame(0, $again->getExitCode(), $again->getErrorOutput());
        $this->assertSame("OTHER='1'\n", $this->run->read('tmp/stack/run.env'));
    }

    #[Test]
    public function the_run_env_is_the_last_env_file_and_required(): void
    {
        $base = Yaml::parseFile(\dirname(__DIR__, 3) . '/compose.local.yaml');
        $this->assertIsArray($base);

        $this->assertSame(['path' => '${STACK_RUN_ENV:?}', 'required' => true], $base['x-env-files'][\count($base['x-env-files']) - 1]);
        $this->assertSame($base['x-env-files'], $base['services']['worker']['env_file']);
    }

    #[Test]
    public function a_compose_call_on_a_stack_minted_before_run_env_backfills_it(): void
    {
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());
        $older = \str_replace("STACK_RUN_ENV={$this->run->repo}/tmp/stack/run.env\n", '', $this->run->read('tmp/stack/compose.env'));
        $this->run->write('tmp/stack/compose.env', $older);
        $this->run->write('tmp/stack/run.env', null);

        $this->assertSame(0, $this->run->stack([], 'recreate')->getExitCode());

        $this->assertSame($older . "STACK_RUN_ENV={$this->run->repo}/tmp/stack/run.env\n", $this->run->read('tmp/stack/compose.env'));
        $this->assertSame('', $this->run->read('tmp/stack/run.env'));
    }

    #[Test]
    public function up_passes_a_pair_refusal_through_with_its_code(): void
    {
        $this->run->knob('pair-checkout', '75');

        $this->assertRefusedBeforeBuild($this->run->stack([], 'up'), 75, 'stub pair checkout refusal');
    }

    #[Test]
    public function up_in_a_worktree_with_a_pair_file_that_fails_its_checks_refuses_rather_than_running_unpaired(): void
    {
        $this->run->write('tmp/alz-admin-pair', "/gone\n");

        $this->assertRefusedBeforeBuild($this->run->stack([], 'up'), 78, 'stub pair checkout refusal');
    }

    #[Test]
    public function the_main_checkout_with_alz_admin_set_refuses_a_failed_pair_rather_than_running_unpaired(): void
    {
        $this->run->knob('is-worktree', '0');

        $this->assertRefusedBeforeBuild($this->run->stack(['ALZ_ADMIN' => '/gone'], 'up'), 78, 'stub pair checkout refusal');
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode(), 'the main checkout without ALZ_ADMIN is unpaired');
    }

    #[Test]
    public function a_paired_up_passes_an_unresolved_paired_stack_through(): void
    {
        $this->run->pair();
        $this->run->knob('pair-env-code', '78');

        $this->assertRefusedBeforeBuild($this->run->stack([], 'up'), 78, 'stub pair env refusal');
    }

    #[Test]
    public function a_paired_up_refuses_a_supabase_url_that_is_not_loopback_http(): void
    {
        $this->run->pair();
        $this->run->knob('pair-env', \str_replace('http://127.0.0.1:40021', 'https://example.supabase.co', StackStubRun::PAIRED_ENV));

        $this->assertRefusedBeforeBuild($this->run->stack([], 'up'), 78, 'the paired SUPABASE_URL is not http://<loopback>:<port>: https://example.supabase.co');
        $this->assertFileDoesNotExist("{$this->run->repo}/tmp/stack/compose.env");
    }

    #[Test]
    public function a_paired_up_refuses_beside_the_worktrees_own_postgres_and_names_stack_down(): void
    {
        $this->assertSame(0, $this->run->stack([], 'db-up')->getExitCode());
        $this->run->pair();
        $this->run->clearCalls();
        $php = $this->run->phpCalls();

        $up = $this->run->stack([], 'up');

        $this->assertRefusedBeforeBuild($up, 75, "project {$this->run->project} has its own Postgres (pgsql), which a paired stack never uses; run make stack-down first");
        $this->assertSame($php, $this->run->phpCalls());
    }

    #[Test]
    public function a_paired_up_refuses_a_paired_database_that_ran_a_migration_this_worktree_lacks(): void
    {
        $this->run->pair();
        $this->run->write('database/migrations/2026_01_01_000000_known.php', "<?php\n");
        $this->run->knob('php-r', "2026_01_01_000000_known\n2026_02_02_000000_stray\n");

        $up = $this->run->stack([], 'up');

        $this->assertRefusedBeforeBuild($up, 75, 'the paired database ran 1 migration(s) with no file in this worktree\'s database/migrations ( 2026_02_02_000000_stray ); run make db-reset-full');
        $this->assertStringNotContainsString('artisan migrate', $this->run->phpCalls());
    }

    #[Test]
    public function a_main_checkout_paired_up_refuses_a_migration_it_lacks_and_never_names_a_reset(): void
    {
        $this->run->pair();
        $this->run->knob('is-worktree', '0');
        $this->run->write('database/migrations/2026_01_01_000000_known.php', "<?php\n");
        $this->run->knob('php-r', "2026_01_01_000000_known\n2026_02_02_000000_stray\n");

        $up = $this->run->stack(['ALZ_ADMIN' => '/stub/alz-admin'], 'up');

        $this->assertRefusedBeforeBuild($up, 75, 'the paired database ran 1 migration(s) with no file in this checkout\'s database/migrations ( 2026_02_02_000000_stray ); pull or merge develop so this checkout has them, then retry');
        $this->assertStringNotContainsString('db-reset-full', $up->getErrorOutput());
        $this->assertStringNotContainsString('artisan migrate', $this->run->phpCalls());
    }

    #[Test]
    public function a_paired_up_migrates_a_paired_database_whose_migrations_this_worktree_has(): void
    {
        $this->run->pair();
        $this->run->write('database/migrations/2026_01_01_000000_known.php', "<?php\n");
        $this->run->knob('php-r', "2026_01_01_000000_known\n");

        $up = $this->run->stack([], 'up');

        $this->assertSame(0, $up->getExitCode(), $up->getErrorOutput());
        $this->assertStringContainsString('artisan migrate --force --no-interaction', $this->run->phpCalls());
    }

    #[Test]
    public function a_paired_up_fails_when_the_app_cannot_reach_the_paired_database(): void
    {
        $this->run->pair();
        $this->run->knob('fail', 'exec');

        $this->assertRefusal($this->run->stack([], 'up'), 1, 'the app cannot reach the paired database through the relay');
    }

    #[Test]
    public function db_up_refuses_in_a_paired_checkout_and_names_unpair(): void
    {
        $this->run->pair();

        $this->assertRefusedBeforeBuild($this->run->stack([], 'db-up'), 75, 'this checkout is paired, so its database is the paired stack\'s; run make unpair to use its own Postgres');
        $this->assertSame([], $this->containers());
    }

    #[Test]
    public function db_up_refuses_in_a_main_checkout_paired_through_alz_admin_and_names_unsetting_it(): void
    {
        $this->run->pair();
        $this->run->knob('is-worktree', '0');

        $this->assertRefusedBeforeBuild($this->run->stack(['ALZ_ADMIN' => '/stub/alz-admin'], 'db-up'), 75, 'this checkout is paired, so its database is the paired stack\'s; unset ALZ_ADMIN to use its own Postgres');
        $this->assertSame([], $this->containers());
    }

    #[Test]
    public function status_exits_0_with_app_containers_1_without_and_69_when_docker_cannot_be_read(): void
    {
        $down = $this->run->stack([], 'status');
        $this->assertSame(1, $down->getExitCode(), $down->getErrorOutput());
        $this->assertSame("down project={$this->run->project}\n", $down->getOutput());

        $this->run->pair();
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());
        $up = $this->run->stack([], 'status');
        $this->assertSame(0, $up->getExitCode(), $up->getErrorOutput());
        $this->assertSame("up project={$this->run->project}\n", $up->getOutput());

        $this->run->knob('fail', 'ps');
        $this->assertRefusal($this->run->stack([], 'status'), 69, "cannot read docker's containers (project {$this->run->project})");
        $this->assertRefusal($this->run->stack([], 'status', 'extra'), 64, 'status takes no arguments');
    }

    #[Test]
    public function port_logs_curl_and_down_take_the_paired_mode_from_the_relay_container(): void
    {
        $this->run->pair();
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());
        $this->run->knob('pair-checkout', '78');
        $this->run->clearCalls();

        $this->assertSame("5000\n", $this->run->stack([], 'port')->getOutput());
        $this->assertSame("stub log of -f relay\n", $this->run->stack([], 'logs', 'relay')->getOutput());
        $this->assertSame(0, $this->run->stack([], 'curl', 'GET', '/up')->getExitCode());
        $this->assertSame(0, $this->run->stack([], 'down')->getExitCode());

        $composeCalls = \array_values(\array_filter(\explode("\n", $this->run->calls()), static fn(string $call): bool => \str_starts_with($call, 'compose ')));
        $this->assertCount(4, $composeCalls);

        foreach ($composeCalls as $call) {
            $this->assertStringContainsString('compose.local.paired.yaml', $call);
            $this->assertStringNotContainsString('--profile own-postgres', $call);
        }

        $this->assertStringContainsString('port relay 8000', $composeCalls[0]);
        $this->assertSame([], $this->run->resources($this->run->project));
        $this->assertCount(4, $this->run->sharedImages(), 'a plain down keeps the local, runtime, relay and baked Postgres images');
    }

    #[Test]
    public function an_admin_up_starts_a_stopped_paired_stack_then_the_stack_then_an_allowlisted_loopback_admin_server(): void
    {
        $this->run->pair();
        $this->run->knob('pair-status', '69');
        $port = $this->run->readAdminPort();
        $shell = ['ENABLE_QUICKBOOKS_SYNC' => 'from-shell', 'QUICKBOOKS_BACKFILL_FLOOR_DATE' => '1999-01-01', 'SUPABASE_URL' => 'http://shell', 'AUTH_HOOK_SECRET' => 'shell'];

        $up = $this->run->stack($shell, 'up', '--admin', '--env', 'QUICKBOOKS_BACKFILL_FLOOR_DATE=2026-10-01', '--admin-env', 'ENABLE_QUICKBOOKS_SYNC=true');

        $this->assertSame(0, $up->getExitCode(), $up->getErrorOutput());
        $this->assertSame("project={$this->run->project}\nurl=http://127.0.0.1:5000\nport=5000\nadmin_url=http://127.0.0.1:{$port}\n", $up->getOutput());
        $this->assertSame("-C {$this->run->repo} supabase-start\n", $this->run->makeCalls());
        $this->assertSame("{$this->run->admin()}\n", $this->run->read('tmp/stack/admin-started-paired-stack'));
        $this->assertSame("QUICKBOOKS_BACKFILL_FLOOR_DATE='2026-10-01'\n", $this->run->read('tmp/stack/run.env'));
        $this->assertSame("--dir {$this->run->admin()} dev --hostname 127.0.0.1\n", $this->run->pnpmCalls());
        $env = $this->run->adminEnv();
        $this->assertStringContainsString("\nPORT={$port}\n", "\n{$env}");
        $this->assertStringContainsString("\nCORE_API_URL=http://127.0.0.1:5000/api\n", "\n{$env}");
        $this->assertStringContainsString("\nENABLE_QUICKBOOKS_SYNC=true\n", "\n{$env}");

        foreach (['QUICKBOOKS_BACKFILL_FLOOR_DATE', 'SUPABASE_URL', 'AUTH_HOOK_SECRET'] as $key) {
            $this->assertStringNotContainsString("\n{$key}=", "\n{$env}");
        }

        $this->assertTrue(StackStubRun::accepts($port));
        $this->assertSame("{$port}\n", \explode("\n", $this->run->read('tmp/stack/admin.pid'), 3)[2]);
        $this->assertStringContainsString("  admin   http://127.0.0.1:{$port}   alz-admin dev server", $up->getErrorOutput());
        $this->assertStringContainsString("\n  bin/stack up --admin          apply", $up->getErrorOutput());
        $this->assertSame(0, $this->run->stack([], 'status')->getExitCode());

        $down = $this->run->stack([], 'down');

        $this->assertSame(0, $down->getExitCode(), $down->getErrorOutput());
        $this->assertStringContainsString("run -- pnpm exec supabase stop --no-backup\n", $this->run->pairCalls());
        $this->assertFalse(StackStubRun::accepts($port));
        $this->assertSame(1, $this->run->stack([], 'status')->getExitCode());
        $this->assertDirectoryDoesNotExist("{$this->run->repo}/tmp/stack");
    }

    #[Test]
    public function a_re_up_refuses_an_alz_stack_port_other_than_the_running_port(): void
    {
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());
        $this->run->clearCalls();

        $this->assertRefusal($this->run->stack(['ALZ_STACK_PORT' => '8000'], 'up'), 75, 'runs on port 5000, not ALZ_STACK_PORT=8000');
        $this->assertDoesNotMatchRegularExpression('/^(build|run) |^compose .* up /m', $this->run->calls());
        $this->assertSame(0, $this->run->stack(['ALZ_STACK_PORT' => '5000'], 'up')->getExitCode(), 'the running port re-ups');
        $this->run->knob('fail', 'port');
        $this->assertRefusal($this->run->stack(['ALZ_STACK_PORT' => '5000'], 'up'), 75, 'runs on port unknown, not ALZ_STACK_PORT=5000');
    }

    #[Test]
    public function an_admin_up_leaves_a_running_paired_stack_to_its_owner_on_down(): void
    {
        $this->run->pair();

        $this->assertSame(0, $this->run->stack([], 'up', '--admin')->getExitCode());
        $this->assertSame('', $this->run->makeCalls());
        $this->assertFileDoesNotExist("{$this->run->repo}/tmp/stack/admin-started-paired-stack");

        $this->assertSame(0, $this->run->stack([], 'down')->getExitCode());
        $this->assertDoesNotMatchRegularExpression('/^run /m', $this->run->pairCalls());
    }

    #[Test]
    public function a_second_admin_up_restarts_the_admin_server_on_the_current_port(): void
    {
        $this->run->pair();
        $this->assertSame(0, $this->run->stack([], 'up', '--admin')->getExitCode());
        $first = (int) $this->run->read('tmp/stack/admin.pid');
        $this->run->knob('port-relay', "127.0.0.1:5001\n");

        $again = $this->run->stack([], 'up', '--admin');

        $this->assertSame(0, $again->getExitCode(), $again->getErrorOutput());
        $second = (int) $this->run->read('tmp/stack/admin.pid');
        $this->assertNotSame($first, $second);
        $this->assertProcessGone($first, 'the first admin server is gone');
        $this->assertStringContainsString("\nCORE_API_URL=http://127.0.0.1:5001/api\n", "\n{$this->run->adminEnv()}");
        $this->assertStringContainsString('recreated app and worker only', $again->getErrorOutput());
    }

    #[Test]
    public function an_admin_up_whose_server_never_listens_fails_after_its_wait_naming_the_log(): void
    {
        $this->run->pair();
        $this->run->knob('pair-status', '69');
        $this->run->knob('admin-listen', 'no');

        $up = $this->run->stack(['ALZ_STACK_ADMIN_WAIT' => '1'], 'up', '--admin');

        $this->assertNotSame(0, $up->getExitCode());
        $this->assertStringContainsString("{$this->run->repo}/tmp/stack/admin.log", $up->getErrorOutput());
        $this->assertStringContainsString('run bin/stack down', $up->getErrorOutput());
        $this->assertFileDoesNotExist("{$this->run->repo}/tmp/stack/admin.pid", 'the failed wait stopped the server it started');
        $this->assertSame('', $up->getOutput());
    }

    #[Test]
    public function down_after_a_failed_admin_up_stops_the_paired_stack_it_started_with_its_volumes(): void
    {
        $this->run->pair();
        $this->run->knob('pair-status', '69');
        $this->run->knob('admin-listen', 'no');
        $this->assertNotSame(0, $this->run->stack(['ALZ_STACK_ADMIN_WAIT' => '1'], 'up', '--admin')->getExitCode());

        $down = $this->run->stack([], 'down');

        $this->assertSame(0, $down->getExitCode(), $down->getErrorOutput());
        $this->assertStringContainsString("run -- pnpm exec supabase stop --no-backup\n", $this->run->pairCalls());
        $this->assertDirectoryDoesNotExist("{$this->run->repo}/tmp/stack");
    }

    #[Test]
    public function a_failed_paired_stack_start_stops_it_and_exits_with_the_start_code(): void
    {
        $this->run->pair();
        $this->run->knob('pair-status', '69');
        $this->run->knob('make', '2');

        $up = $this->run->stack([], 'up', '--admin');

        $this->assertSame(2, $up->getExitCode(), $up->getErrorOutput());
        $this->assertStringContainsString("run -- pnpm exec supabase stop --no-backup\n", $this->run->pairCalls());
        $this->assertFileDoesNotExist("{$this->run->repo}/tmp/stack/admin-started-paired-stack");
        $this->assertDoesNotMatchRegularExpression('/^build |^compose .* up /m', $this->run->calls());
    }

    #[Test]
    public function down_never_stops_a_marked_paired_stack_once_the_pair_moved(): void
    {
        $this->run->pair();
        $this->run->write('tmp/stack/admin-started-paired-stack', "/elsewhere/alz-admin\n");

        $down = $this->run->stack([], 'down');

        $this->assertSame(1, $down->getExitCode());
        $this->assertStringContainsString('/elsewhere/alz-admin, which is no longer this worktree\'s pair', $down->getErrorOutput());
        $this->assertDoesNotMatchRegularExpression('/^run /m', $this->run->pairCalls());
        $this->assertSame("/elsewhere/alz-admin\n", $this->run->read('tmp/stack/admin-started-paired-stack'));
        $this->assertSame(['admin-started-paired-stack'], \array_values(\array_diff(\scandir("{$this->run->repo}/tmp/stack") ?: [], ['.', '..'])));
        $this->assertSame(0, $this->run->stack([], 'status')->getExitCode(), 'a pending paired-stack stop keeps the stack up');
    }

    #[Test]
    public function status_exits_0_while_the_recorded_admin_server_runs_without_containers(): void
    {
        $admin = $this->run->recordAdminServer();

        $status = $this->run->stack([], 'status');

        $admin->stop(0);
        $this->assertSame(0, $status->getExitCode(), $status->getErrorOutput());
        $this->assertSame("up project={$this->run->project}\n", $status->getOutput());
    }

    #[Test]
    public function a_recorded_pid_with_another_start_time_is_never_the_admin_server(): void
    {
        $other = $this->run->recordAdminServer();
        $record = \explode("\n", $this->run->read('tmp/stack/admin.pid'));
        $this->run->write('tmp/stack/admin.pid', "{$record[0]}\nMon Jan  1 00:00:00 2001\n{$record[2]}\n");

        $status = $this->run->stack([], 'status');
        $down = $this->run->stack([], 'down');

        $this->assertSame(1, $status->getExitCode());
        $this->assertSame(0, $down->getExitCode(), $down->getErrorOutput());
        $this->assertTrue($other->isRunning(), 'down never signals a reused PID');
        $other->stop(0);
    }

    #[Test]
    public function logs_admin_prints_the_admin_log_and_follows_it_until_the_server_exits(): void
    {
        $this->run->write('tmp/stack/admin.log', "first admin line\nsecond admin line\n");
        $admin = $this->run->recordAdminServer();

        $logs = $this->run->startStack([], 'logs', 'admin');

        for ($i = 0; $i < 100 && !\str_contains($logs->getOutput(), 'second admin line'); $i++) {
            \usleep(100_000);
        }

        $admin->stop(0);
        $logs->wait();
        $this->assertSame(0, $logs->getExitCode(), $logs->getErrorOutput());
        $this->assertSame("first admin line\nsecond admin line\n", $logs->getOutput());
    }

    #[Test]
    public function logs_admin_refuses_a_stack_without_an_admin_log(): void
    {
        $this->assertRefusal($this->run->stack([], 'logs', 'admin'), 1, 'no admin server log');
    }

    #[Test]
    public function the_paired_override_merges_the_paired_keys_into_the_stack_env_and_relays_the_paired_ports(): void
    {
        $root = \dirname(__DIR__, 3);
        $base = Yaml::parseFile("{$root}/compose.local.yaml", Yaml::PARSE_CUSTOM_TAGS);
        $paired = Yaml::parseFile("{$root}/compose.local.paired.yaml", Yaml::PARSE_CUSTOM_TAGS);
        $this->assertIsArray($base);
        $this->assertIsArray($paired);
        $expected = [
            'SUPABASE_URL' => '${STACK_PAIRED_SUPABASE_URL:?}',
            'DB_HOST' => '127.0.0.1',
            'DB_PORT' => '${STACK_PAIRED_DB_PORT:?}',
            'DB_DATABASE' => '${STACK_PAIRED_DB_DATABASE:?}',
            'DB_USERNAME' => '${STACK_PAIRED_DB_USERNAME:?}',
            'DB_PASSWORD' => '${STACK_PAIRED_DB_PASSWORD:?}',
            'DB_URL' => '',
            'SHOPWIRED_SALE_CATEGORY_ID' => '${STACK_PAIRED_SHOPWIRED_SALE_CATEGORY_ID:?}',
        ];
        $this->assertSame([], \array_diff_key($expected, $base['x-stack-env']), 'every paired key overrides an x-stack-env key');

        foreach (['app', 'worker'] as $service) {
            $definition = $paired['services'][$service];
            $this->assertSame('service:relay', $definition['network_mode']);
            $this->assertInstanceOf(TaggedValue::class, $definition['depends_on']);
            $this->assertSame('override', $definition['depends_on']->getTag());
            $this->assertSame(['relay', 'redis'], \array_keys($definition['depends_on']->getValue()));
            $this->assertSame($expected, $definition['environment'], 'a plain merge, never !override');
        }

        $this->assertInstanceOf(TaggedValue::class, $paired['services']['app']['ports']);
        $this->assertSame('reset', $paired['services']['app']['ports']->getTag());
        $relay = $paired['services']['relay']['environment'];
        $this->assertSame('${STACK_PAIRED_API_PORT:?}', $relay['RELAY_API_PORT']);
        $this->assertSame('${STACK_PAIRED_DB_PORT:?}', $relay['PGPORT']);
        $this->assertDoesNotMatchRegularExpression('/5432[12]/', (string) \file_get_contents("{$root}/compose.local.paired.yaml"));
        $this->assertFileDoesNotExist("{$root}/compose.local.shared-supabase.yaml");

        foreach (['seed', 'pgsql', 'pgsql-init'] as $service) {
            $this->assertArrayNotHasKey($service, $paired['services']);
            $this->assertSame(['own-postgres'], $base['services'][$service]['profiles']);
        }
    }

    #[Test]
    public function db_up_starts_only_the_stack_postgres_migrates_it_from_the_host_and_never_prints_the_password(): void
    {
        $this->run->knob('port-pgsql', "127.0.0.1:55001\n");

        $up = $this->run->stack([], 'db-up');

        $this->assertSame(0, $up->getExitCode(), $up->getErrorOutput());
        $this->assertSame("project={$this->run->project}\ndb_port=55001\n", $up->getOutput());
        $calls = $this->run->calls();
        $this->assertMatchesRegularExpression('/^compose -p \S+ .*-f \S+\/compose\.local\.yaml --profile own-postgres .*up -d --wait --wait-timeout 300 pgsql$/m', $calls);
        $this->assertMatchesRegularExpression('/^compose -p \S+ .*--profile own-postgres .*up -d --no-deps pgsql-init$/m', $calls);
        $this->assertLessThan(\mb_strpos($calls, '--no-deps pgsql-init'), \mb_strpos($calls, '--wait-timeout 300 pgsql'));
        $this->assertStringNotContainsString('-migrate', $calls, 'the baked image is already migrated');
        $this->assertStringNotContainsString('build ', $calls);
        $this->assertStringNotContainsString(' app worker', $calls);
        $this->assertSame(
            "artisan migrate --force --no-interaction | DB_HOST=127.0.0.1 DB_PORT=55001 DB_URL= DB_PASSWORD=set\n",
            $this->run->phpCalls(),
        );
        $this->assertStringNotContainsString($this->dbPassword(), $up->getOutput() . $up->getErrorOutput());
        $this->assertSame($this->dbOnlyContainers(), $this->containers());
    }

    #[Test]
    public function db_up_migrates_the_stack_postgres_even_when_the_caller_names_another_database(): void
    {
        $this->run->knob('port-pgsql', "127.0.0.1:55001\n");

        $up = $this->run->stack(['DB_HOST' => '127.0.0.1', 'DB_PORT' => '54322', 'DB_URL' => 'postgresql://postgres:x@127.0.0.1:54322/postgres'], 'db-up');

        $this->assertSame(0, $up->getExitCode(), $up->getErrorOutput());
        $this->assertStringContainsString('DB_HOST=127.0.0.1 DB_PORT=55001 DB_URL= DB_PASSWORD=set', $this->run->phpCalls());
    }

    #[Test]
    public function db_up_on_a_running_database_only_migrates_again(): void
    {
        $this->assertSame(0, $this->run->stack([], 'db-up')->getExitCode());
        $env = $this->run->read('tmp/stack/compose.env');
        $this->run->clearCalls();

        $again = $this->run->stack([], 'db-up');

        $this->assertSame(0, $again->getExitCode(), $again->getErrorOutput());
        $this->assertStringNotContainsString(' up ', $this->run->calls());
        $this->assertSame($env, $this->run->read('tmp/stack/compose.env'));
        $this->assertSame(2, \mb_substr_count($this->run->phpCalls(), 'artisan migrate'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function dbOneShots(): iterable
    {
        yield 'pgsql-init' => ['pgsql-init'];
    }

    #[Test]
    #[DataProvider('dbOneShots')]
    public function db_up_refuses_a_one_shot_that_did_not_complete_and_migrates_nothing(string $service): void
    {
        $this->run->knob("wait-{$service}", "1\n");

        $this->assertRefusal($this->run->stack([], 'db-up'), 75, "{$service} did not complete (exit 1)");
        $this->assertSame('', $this->run->phpCalls());
    }

    #[Test]
    public function db_up_fails_when_the_host_migrate_fails(): void
    {
        $this->run->knob('fail', 'php');

        $this->assertRefusal($this->run->stack([], 'db-up'), 1, "php artisan migrate failed against {$this->run->project}'s Postgres");
    }

    #[Test]
    public function db_env_prints_the_stack_postgres_as_host_connection_keys(): void
    {
        $this->run->knob('port-pgsql', "127.0.0.1:55001\n");
        $this->assertSame(0, $this->run->stack([], 'db-up')->getExitCode());

        $env = $this->run->stack([], 'db-env');

        $this->assertSame(0, $env->getExitCode(), $env->getErrorOutput());
        $this->assertSame(
            "DB_CONNECTION=pgsql\nDB_HOST=127.0.0.1\nDB_PORT=55001\nDB_DATABASE=postgres\nDB_USERNAME=postgres\n"
            . "DB_PASSWORD={$this->dbPassword()}\nDB_SSLMODE=disable\nDB_URL=\n",
            $env->getOutput(),
        );
        $this->assertStringContainsString('--profile own-postgres --env-file', $this->run->calls());
        $this->assertStringContainsString('port pgsql 5432', $this->run->calls());
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function dbEnvRefusals(): iterable
    {
        yield 'stopped pgsql' => [['state-pgsql' => 'exited'], 'pgsql is not running'];
        yield 'pgsql-init not done' => [['state-pgsql-init' => 'running'], 'pgsql-init has not completed'];
        yield 'pgsql-init failed' => [['state-pgsql-init' => 'exited 1'], 'pgsql-init has not completed'];
        yield 'blank port' => [['port-pgsql' => ''], "pgsql publishes no loopback port (got '')"];
        yield 'non-loopback port' => [['port-pgsql' => "0.0.0.0:55001\n"], "pgsql publishes no loopback port (got '0.0.0.0:55001')"];
        yield 'Supabase DB port' => [['port-pgsql' => "127.0.0.1:54322\n"], "pgsql is published on 54322, the developer's Supabase port"];
        yield 'Supabase API port' => [['port-pgsql' => "127.0.0.1:54321\n"], 'pgsql is published on 54321'];
    }

    /**
     * @param array<string, string> $knobs
     */
    #[Test]
    #[DataProvider('dbEnvRefusals')]
    public function db_env_refuses_a_database_it_cannot_vouch_for_and_names_db_up(array $knobs, string $message): void
    {
        $this->assertSame(0, $this->run->stack([], 'db-up')->getExitCode());

        foreach ($knobs as $name => $value) {
            $this->run->knob($name, $value);
        }

        $env = $this->run->stack([], 'db-env');

        $this->assertRefusal($env, 75, $message);
        $this->assertStringContainsString('make db-up', $env->getErrorOutput());
    }

    #[Test]
    public function db_env_refuses_a_worktree_without_the_generated_env(): void
    {
        $this->assertRefusal($this->run->stack([], 'db-env'), 75, 'no database for this worktree (no tmp/stack/compose.env');
    }

    #[Test]
    public function db_reset_recreates_the_postgres_under_the_same_password_and_recreates_a_running_app(): void
    {
        $this->assertSame(0, $this->run->stack([], 'up')->getExitCode());
        $env = $this->run->read('tmp/stack/compose.env');
        $this->run->clearCalls();

        $reset = $this->run->stack([], 'db-reset');

        $this->assertSame(0, $reset->getExitCode(), $reset->getErrorOutput());
        $this->assertSame("db-reset ok project={$this->run->project}\n", $reset->getOutput());
        $this->assertSame($env, $this->run->read('tmp/stack/compose.env'));
        $ups = \array_values(\array_filter(\explode("\n", $this->run->calls()), static fn(string $call): bool => \str_contains($call, ' up ')));
        $this->assertCount(3, $ups);
        $this->assertStringEndsWith('up -d --wait --wait-timeout 300 --force-recreate pgsql', $ups[0]);
        $this->assertStringEndsWith('up -d --force-recreate --no-deps pgsql-init', $ups[1]);
        $this->assertStringEndsWith('up -d --wait --wait-timeout 900 --force-recreate --no-deps app worker', $ups[2]);
    }

    #[Test]
    public function db_reset_after_a_db_only_start_starts_no_app(): void
    {
        $this->assertSame(0, $this->run->stack([], 'db-up')->getExitCode());
        $this->run->clearCalls();

        $this->assertSame(0, $this->run->stack([], 'db-reset')->getExitCode());

        $this->assertStringNotContainsString('app worker', $this->run->calls());
        $this->assertSame($this->dbOnlyContainers(), $this->containers());
    }

    #[Test]
    public function db_reset_refuses_a_worktree_with_no_database(): void
    {
        $this->assertRefusal($this->run->stack([], 'db-reset'), 75, 'no database for this worktree');
        $this->assertStringNotContainsString(' up ', $this->run->calls());
    }

    #[Test]
    public function up_after_a_db_only_start_takes_the_fresh_up_and_keeps_the_database_password(): void
    {
        $this->assertSame(0, $this->run->stack([], 'db-up')->getExitCode());
        $password = $this->dbPassword();
        $this->run->clearCalls();

        $up = $this->run->stack([], 'up');

        $this->assertSame(0, $up->getExitCode(), $up->getErrorOutput());
        $this->assertStringContainsString('build ', $this->run->calls());
        $ups = \array_values(\array_filter(\explode("\n", $this->run->calls()), static fn(string $call): bool => \str_contains($call, ' up ')));
        $this->assertCount(4, $ups);
        $this->assertStringEndsWith('up -d --wait --wait-timeout 300 --force-recreate pgsql', $ups[0], 'a boot recreates the DB-only Postgres empty');
        $this->assertStringEndsWith('up -d --force-recreate --no-deps pgsql-init', $ups[1]);
        $this->assertStringEndsWith('up -d seed', $ups[2]);
        $this->assertStringEndsWith('up -d --wait --wait-timeout 900 app worker', $ups[3]);
        $this->assertSame($password, $this->dbPassword());
    }

    #[Test]
    public function the_stack_postgres_publishes_an_ephemeral_loopback_port(): void
    {
        $base = Yaml::parseFile(\dirname(__DIR__, 3) . '/compose.local.yaml');
        $this->assertIsArray($base);

        $this->assertSame(['127.0.0.1::5432'], $base['services']['pgsql']['ports']);
    }

    #[Test]
    public function db_up_bakes_the_migrated_baseline_once_and_a_second_worktree_reuses_it(): void
    {
        $image = $this->run->pgsqlImage();
        $this->run->removeSharedImage($image);
        $bake = \preg_quote("compose -p {$this->run->project}-bake -f {$this->run->repo}/database/baseline/compose.yaml --env-file {$this->run->repo}/database/baseline/versions.env", '/');

        $up = $this->run->stack([], 'db-up');

        $this->assertSame(0, $up->getExitCode(), $up->getErrorOutput());
        $this->assertStringContainsString("baking {$image}", $up->getErrorOutput());
        $calls = $this->run->calls();
        $this->assertMatchesRegularExpression("/^{$bake} up -d --wait --wait-timeout 300 pgsql\n{$bake} up -d --no-deps auth-migrate\n/m", $calls);
        $this->assertMatchesRegularExpression("/^commit --change ENV POSTGRES_PASSWORD= --change LABEL alz\\.dev\\.shared=1 \\S+-bake__pgsql {$image}$/m", $calls);
        $this->assertLessThan(\mb_strpos($calls, '--profile own-postgres'), \mb_strpos($calls, "stop --timeout 60 {$this->run->project}-bake__pgsql"));
        $this->assertSame([$image], $this->run->sharedImages());
        $this->assertSame([], $this->run->resources("{$this->run->project}-bake"));
        $this->assertStringContainsString("STACK_PGSQL_IMAGE={$image}\n", $this->run->read('tmp/stack/compose.env'));
        $this->assertStringNotContainsString('BASELINE_DB_PASSWORD', $this->run->read('tmp/stack/compose.env'));

        $this->run->useCheckout('sibling');
        $this->run->clearCalls();

        $this->assertSame(0, $this->run->stack([], 'db-up')->getExitCode());
        $this->assertStringNotContainsString('-bake', $this->run->calls());
    }

    #[Test]
    public function a_failed_bake_names_its_log_removes_the_bake_project_and_starts_no_postgres(): void
    {
        $this->run->removeSharedImage($this->run->pgsqlImage());
        $this->run->knob('wait-realtime-migrate', "1\n");

        $this->assertRefusal($this->run->stack([], 'db-up'), 1, "baking {$this->run->pgsqlImage()} failed: tmp/stack/bake-pgsql.log");
        $this->assertSame([], $this->run->sharedImages());
        $this->assertSame([], $this->run->resources("{$this->run->project}-bake"));
        $this->assertStringContainsString('stub log of --no-color realtime-migrate', $this->run->read('tmp/stack/bake-pgsql.log'));
        $this->assertStringNotContainsString('--profile own-postgres', $this->run->calls());
    }

    #[Test]
    public function db_up_refuses_to_recreate_a_postgres_baked_from_other_inputs_and_names_db_reset(): void
    {
        $this->assertSame(0, $this->run->stack([], 'db-up')->getExitCode());
        $old = $this->run->pgsqlImage();
        $this->run->write('database/baseline/roles.sql', "-- changed\n");
        $this->run->knob('state-pgsql-init', 'running');

        $this->assertRefusal($this->run->stack([], 'db-up'), 75, "Postgres runs {$old}, not the current {$this->run->pgsqlImage()}; run bin/stack db-reset");
        $this->assertStringContainsString("STACK_PGSQL_IMAGE={$old}\n", $this->run->read('tmp/stack/compose.env'));

        $this->assertSame(0, $this->run->stack([], 'db-reset')->getExitCode());
        $this->assertStringContainsString("STACK_PGSQL_IMAGE={$this->run->pgsqlImage()}\n", $this->run->read('tmp/stack/compose.env'));
    }

    #[Test]
    public function a_compose_call_on_a_stack_minted_before_the_baked_postgres_backfills_its_tag(): void
    {
        $this->assertSame(0, $this->run->stack([], 'db-up')->getExitCode());
        $older = \str_replace("STACK_PGSQL_IMAGE={$this->run->pgsqlImage()}\n", '', $this->run->read('tmp/stack/compose.env'));
        $this->run->write('tmp/stack/compose.env', $older);

        $this->run->stack([], 'db-env');

        $this->assertSame($older . "STACK_PGSQL_IMAGE={$this->run->pgsqlImage()}\n", $this->run->read('tmp/stack/compose.env'));
    }

    private function dbPassword(): string
    {
        $this->assertSame(1, \preg_match('/^STACK_DB_PASSWORD=([0-9a-f]{48})$/m', $this->run->read('tmp/stack/compose.env'), $match));

        return $match[1];
    }

    /**
     * @return list<string>
     */
    private function containers(): array
    {
        return \array_values(\array_filter($this->run->resources($this->run->project), static fn(string $resource): bool => \str_starts_with($resource, 'container/')));
    }

    /**
     * @return list<string>
     */
    private function dbOnlyContainers(): array
    {
        return \array_map(fn(string $service): string => "container/{$this->run->project}__{$service}", ['pgsql', 'pgsql-init']);
    }


    private function freePort(): int
    {
        $server = \stream_socket_server('tcp://127.0.0.1:0');
        $this->assertIsResource($server);
        $port = (int) \mb_substr((string) \stream_socket_get_name($server, false), \mb_strlen('127.0.0.1:'));
        \fclose($server);

        return $port;
    }

    private function assertProcessGone(int $pid, string $message): void
    {
        $status = new Process(['ps', '-o', 'stat=', '-p', (string) $pid]);
        $status->run();

        // intentional: a cloud session's init reaps orphans late, so an exited server lingers as a zombie (Z).
        $this->assertMatchesRegularExpression('/\A(Z.*)?\z/', \mb_trim($status->getOutput()), $message);
    }

    private function assertRefusal(Process $process, int $code, string $message): void
    {
        $this->assertSame($code, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString($message, $process->getErrorOutput());
        $this->assertSame('', $process->getOutput());
    }

    private function assertRefusedBeforeBuild(Process $process, int $code, string $message): void
    {
        $this->assertRefusal($process, $code, $message);
        $this->assertStringNotContainsString('build ', $this->run->calls());
        $this->assertStringNotContainsString(' up ', $this->run->calls());
    }
}
