<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Process\Process;

#[CoversNothing]
final class WarmExecutablesTest extends TestCase
{
    private const string SCRIPT = "#!/bin/sh\necho \"ran \$*\"\n";

    private string $root;

    private string $store;

    #[Override]
    protected function setUp(): void
    {
        $this->root = \sys_get_temp_dir() . '/warm-exec-test-' . \bin2hex(\random_bytes(6));
        \mkdir($this->root, 0o700);
        $this->store = "{$this->root}/store";
    }

    #[Override]
    protected function tearDown(): void
    {
        (new Process(['chmod', '-R', 'u+w', $this->root]))->run();
        (new Process(['rm', '-rf', $this->root]))->mustRun();
    }

    #[Test]
    public function a_link_runs_a_read_only_store_entry_with_the_requested_execute_bits(): void
    {
        WarmExecutables::link(self::SCRIPT, "{$this->root}/tool", 0o755, $this->store);

        $target = (string) \readlink("{$this->root}/tool");
        $run = new Process(["{$this->root}/tool", 'once']);
        $run->run();

        $this->assertSame($this->store, \dirname($target));
        $this->assertSame(self::SCRIPT, \file_get_contents($target));
        $this->assertSame(0o555, \fileperms($target) & 0o777);
        $this->assertSame(0o700, \fileperms($this->store) & 0o777);
        $this->assertSame("ran once\n", $run->getOutput());
        $this->assertSame([\basename($target)], \array_values(\array_diff((array) \scandir($this->store), ['.', '..'])), 'no temp file is left behind');
    }

    #[Test]
    public function the_warm_up_runs_no_line_of_the_script(): void
    {
        WarmExecutables::path("#!/bin/sh\ntouch '{$this->root}/ran'\n", store: $this->store);

        $this->assertFileDoesNotExist("{$this->root}/ran");
    }

    #[Test]
    public function content_with_multibyte_characters_is_published_byte_for_byte(): void
    {
        $script = "#!/bin/sh\n# em dash — and pound £\necho \"ran \$*\"\n";

        $entry = WarmExecutables::path($script, store: $this->store);

        $this->assertSame($script, \file_get_contents($entry));
    }

    #[Test]
    public function a_second_call_reuses_the_entry(): void
    {
        $first = WarmExecutables::path(self::SCRIPT, store: $this->store);
        $inode = \fileinode($first);

        $this->assertSame($first, WarmExecutables::path(self::SCRIPT, store: $this->store));
        \clearstatcache();
        $this->assertSame($inode, \fileinode($first));
    }

    #[Test]
    public function the_entry_depends_on_content_and_mode(): void
    {
        $entry = WarmExecutables::path(self::SCRIPT, store: $this->store);

        $this->assertNotSame($entry, WarmExecutables::path(self::SCRIPT . "\n", store: $this->store));
        $this->assertNotSame($entry, WarmExecutables::path(self::SCRIPT, 0o444, store: $this->store));
        $this->assertSame(0o444, \fileperms(WarmExecutables::path(self::SCRIPT, 0o644, store: $this->store)) & 0o777);
    }

    #[Test]
    public function a_store_directory_with_another_mode_is_refused(): void
    {
        \mkdir($this->store, 0o755);
        \chmod($this->store, 0o755);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('mode 755, expected owner');

        WarmExecutables::path(self::SCRIPT, store: $this->store);
    }

    #[Test]
    public function a_symlinked_store_directory_is_refused(): void
    {
        \mkdir("{$this->root}/elsewhere", 0o700);
        \symlink("{$this->root}/elsewhere", $this->store);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('is not a directory');

        WarmExecutables::path(self::SCRIPT, store: $this->store);
    }

    #[Test]
    public function an_entry_whose_content_changed_is_rewritten_before_reuse(): void
    {
        $entry = WarmExecutables::path(self::SCRIPT, store: $this->store);
        \chmod($entry, 0o755);
        \file_put_contents($entry, "#!/bin/sh\necho tampered\n");
        \chmod($entry, 0o555);

        $this->assertSame($entry, WarmExecutables::path(self::SCRIPT, store: $this->store));
        $this->assertSame(self::SCRIPT, \file_get_contents($entry));
    }

    #[Test]
    public function an_entry_whose_mode_changed_is_rewritten_before_reuse(): void
    {
        $entry = WarmExecutables::path(self::SCRIPT, store: $this->store);
        \chmod($entry, 0o755);

        WarmExecutables::path(self::SCRIPT, store: $this->store);

        \clearstatcache();
        $this->assertSame(0o555, \fileperms($entry) & 0o777);
    }

    #[Test]
    public function a_write_through_a_link_fails(): void
    {
        WarmExecutables::link(self::SCRIPT, "{$this->root}/tool", store: $this->store);

        $this->assertSame(0, \fileperms("{$this->root}/tool") & 0o222, 'the entry has no write bits');

        // intentional: root ignores write bits (the CI dev image runs as root), so only an unprivileged writer can be refused.
        if (\posix_geteuid() === 0) {
            return;
        }

        $write = new Process(['sh', '-c', 'echo overwritten >"$0"', "{$this->root}/tool"]);

        $this->assertNotSame(0, $write->run());
        $this->assertSame(self::SCRIPT, \file_get_contents("{$this->root}/tool"));
    }
}
