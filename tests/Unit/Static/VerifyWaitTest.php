<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use Tests\Unit\Static\Support\VerifyStubRun;

#[CoversNothing]
#[Group('repo-static')]
final class VerifyWaitTest extends TestCase
{
    private VerifyStubRun $run;

    private ?Process $background = null;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->run = new VerifyStubRun();
        $this->run->commit();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->background?->stop(0);
        $hung = "{$this->run->root}/hung-build";

        if (\is_file($hung)) {
            (new Process(['kill', \mb_trim((string) \file_get_contents($hung))]))->run();
        }

        $this->run->remove();

        parent::tearDown();
    }

    #[Test]
    public function it_relays_a_finished_up_with_its_result_lines(): void
    {
        $this->assertSame(0, $this->run->verify('up')->getExitCode());

        $wait = $this->run->verify('wait');

        $this->assertSame(0, $wait->getExitCode(), $wait->getErrorOutput());
        $this->assertStringContainsString("build=up\nexit=0\n", $wait->getOutput());
        $this->assertStringContainsString("run_id={$this->run->project}\nbase_url=http://127.0.0.1:5000\nevidence={$this->run->evidence}\n", $wait->getOutput());
    }

    #[Test]
    public function an_up_that_dies_under_set_e_records_its_code_and_wait_relays_it(): void
    {
        $this->run->knob('fail', 'port');

        $up = $this->run->verify('up');
        $wait = $this->run->verify('wait');

        $this->assertSame(1, $up->getExitCode());
        $this->assertSame("1\n", $this->record('exit'));
        $this->assertSame(1, $wait->getExitCode());
        $this->assertStringContainsString('verify: up exited 1: no message; see', $wait->getErrorOutput());
    }

    #[Test]
    public function a_refusal_is_recorded_with_its_message(): void
    {
        $this->run->addResource('container', $this->run->project, 'app');

        $this->assertSame(75, $this->run->verify('up')->getExitCode());
        $wait = $this->run->verify('wait');

        $this->assertSame(1, $wait->getExitCode(), 'a build\'s own 75 must not read as "still running"');
        $this->assertStringContainsString("exit=75\n", $wait->getOutput());
        $this->assertStringContainsString('a run is already up for this worktree', $wait->getErrorOutput());
        $this->assertStringContainsString('action: ', $wait->getErrorOutput());
    }

    #[Test]
    public function baseline_records_its_exit_code_too(): void
    {
        $this->run->headUp('caller-supabase');

        $this->assertSame(69, $this->run->verify('baseline')->getExitCode());
        $wait = $this->run->verify('wait');

        $this->assertSame(69, $wait->getExitCode());
        $this->assertStringContainsString("build=baseline\nexit=69\n", $wait->getOutput());
    }

    #[Test]
    public function it_exits_75_with_a_retry_hint_while_the_build_runs(): void
    {
        $this->startHungUp();

        $wait = $this->run->verify('wait', '--timeout', '1');

        $this->assertSame(75, $wait->getExitCode());
        $this->assertStringContainsString('verify: wait: up is still running', $wait->getErrorOutput());
        $this->assertStringContainsString("action: retry: run {$this->entry()} wait --evidence {$this->run->evidence}", $wait->getErrorOutput());
    }

    #[Test]
    public function a_terminated_up_records_the_signal_not_success(): void
    {
        $this->startHungUp();

        (new Process(['kill', '-TERM', (string) $this->background?->getPid()]))->mustRun();
        (new Process(['kill', \mb_trim((string) \file_get_contents("{$this->run->root}/hung-build"))]))->run();
        $this->background?->wait();

        $this->assertSame("143\n", $this->record('exit'));
    }

    #[Test]
    public function past_the_limit_it_stops_the_build_runs_down_and_exits_1(): void
    {
        $this->startHungUp();
        $record = "{$this->run->evidence}/build/status.env";
        $started = \time() - 3600;
        \file_put_contents($record, (string) \preg_replace('/^started=\d+$/m', "started={$started}", (string) \file_get_contents($record)));

        $wait = $this->run->verify('wait', '--timeout', '30');

        $this->assertSame(1, $wait->getExitCode(), $wait->getErrorOutput());
        $this->assertStringContainsString('up passed its 1800s limit; wait stopped it and ran down', $wait->getErrorOutput());
        $this->assertFalse($this->background?->isRunning());
        $this->assertSame([], $this->run->resources($this->run->project));
    }

    #[Test]
    public function it_refuses_a_dir_no_build_started_on(): void
    {
        $wait = $this->run->verify('wait');

        $this->assertSame(1, $wait->getExitCode());
        $this->assertStringContainsString('wait: no up or baseline has started on', $wait->getErrorOutput());
    }

    #[Test]
    public function it_refuses_a_timeout_past_590_seconds(): void
    {
        $wait = $this->run->verify('wait', '--timeout', '600');

        $this->assertSame(64, $wait->getExitCode());
        $this->assertStringContainsString('--timeout wants 1 to 590 seconds', $wait->getErrorOutput());
    }

    #[Test]
    public function help_documents_wait(): void
    {
        $help = new Process([$this->entry(), 'wait', '--help'], $this->run->repo);
        $help->mustRun();

        $this->assertStringStartsWith('wait --evidence <dir> [--timeout <seconds>]', $help->getOutput());
        $this->assertStringContainsString('exit 75 while it still runs', $help->getOutput());
    }

    private function startHungUp(): void
    {
        $this->run->knob('hang', 'build');
        $this->background = $this->run->command($this->run->evidence, 'up');
        $this->background->start();

        for ($attempt = 0; $attempt < 200 && !\is_file("{$this->run->root}/hung-build"); ++$attempt) {
            \usleep(50_000);
        }

        if (!\is_file("{$this->run->root}/hung-build")) {
            throw new RuntimeException("No build started: {$this->background->getErrorOutput()}");
        }
    }

    private function record(string $key): string
    {
        \preg_match("/^{$key}=(.*)$/m", (string) \file_get_contents("{$this->run->evidence}/build/status.env"), $match);

        return ($match[1] ?? '') . "\n";
    }

    private function entry(): string
    {
        return \dirname(__DIR__, 3) . '/.agents/skills/verify/verify';
    }
}
