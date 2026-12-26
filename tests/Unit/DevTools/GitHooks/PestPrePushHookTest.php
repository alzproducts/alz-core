<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\GitHooks;

use App\DevTools\GitHooks\PestPrePushHook;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Tests\Support\BypassFinals\BypassFinalsSwitch;

#[CoversNothing]
final class PestPrePushHookTest extends TestCase
{
    public function test_it_runs_make_test_changed_with_a_600_second_timeout(): void
    {
        $hook = new PestPrePushHook();

        self::assertSame(['make', 'test-changed'], new ReflectionMethod($hook, 'getProcessCommand')->invoke($hook));
        self::assertSame(600, new ReflectionMethod($hook, 'getTimeout')->invoke($hook));
    }

    // intentional: grouped although it reads no git. The verify test image ships no Makefile.
    #[Group('repo-static')]
    public function test_the_test_changed_target_runs_pest_on_a_generated_config_with_the_test_target_exclusions(): void
    {
        $makefile = (string) \file_get_contents(\dirname(__DIR__, 4) . '/Makefile');

        $pest = self::pestLine($makefile, 'test-changed');

        self::assertMatchesRegularExpression('/ vendor\/bin\/pest --configuration="\$\$config" /', $pest);
        foreach (['--parallel', '--processes=4', '--no-coverage', '--do-not-fail-on-empty-test-suite'] as $flag) {
            self::assertStringContainsString(' ' . $flag . ' ', $pest);
        }

        $excludes = static fn(string $line): array => \preg_match_all('/--exclude-group=[\w-]+/', $line, $m) > 0 ? $m[0] : [];
        self::assertCount(8, $excludes(self::pestLine($makefile, 'test')));
        self::assertSame($excludes(self::pestLine($makefile, 'test')), $excludes($pest));
    }

    /** @return iterable<string, array{string}> */
    public static function splitTargets(): iterable
    {
        yield 'make test' => ['test'];
        yield 'make test-changed (the pre-push hook)' => ['test-changed'];
    }

    // intentional: grouped although it reads no git. The verify test image ships no Makefile.
    #[Group('repo-static')]
    #[DataProvider('splitTargets')]
    public function test_the_target_runs_the_bypass_finals_group_as_a_second_pest_invocation(string $target): void
    {
        $makefile = (string) \file_get_contents(\dirname(__DIR__, 4) . '/Makefile');

        $main = self::pestLine($makefile, $target);
        $group = self::pestLine($makefile, $target, 1);

        self::assertStringContainsString(' --exclude-group=' . BypassFinalsSwitch::GROUP . ' ', $main);
        self::assertStringNotContainsString(BypassFinalsSwitch::VARIABLE . '=1', $main);
        self::assertMatchesRegularExpression('/^\s*' . BypassFinalsSwitch::VARIABLE . '=1 \$\(DB_RUN\) \$\(EXEC\) vendor\/bin\/pest /', $group);
        self::assertStringContainsString(' --group=' . BypassFinalsSwitch::GROUP . ' ', $group);
        self::assertSame(\str_replace(' --exclude-group=' . BypassFinalsSwitch::GROUP, '', self::flags($main)), \str_replace(' --group=' . BypassFinalsSwitch::GROUP, '', self::flags($group)));
    }

    // intentional: grouped although it reads no git. The verify test image ships no Makefile.
    #[Group('repo-static')]
    #[DataProvider('splitTargets')]
    public function test_the_target_runs_the_exclusive_database_group_alone_after_the_parallel_runs(string $target): void
    {
        $makefile = (string) \file_get_contents(\dirname(__DIR__, 4) . '/Makefile');

        $group = self::pestLine($makefile, $target, 2);

        self::assertStringContainsString(' --exclude-group=exclusive-database ', self::pestLine($makefile, $target));
        self::assertStringContainsString(' --group=exclusive-database ', $group);
        self::assertStringNotContainsString('--parallel', $group);
    }

    private static function pestLine(string $makefile, string $target, int $index = 0): string
    {
        \preg_match('/^' . \preg_quote($target, '/') . ':[^\n]*\n((?:\t[^\n]*\n)+)/m', $makefile, $recipe);
        \preg_match_all('/^.*vendor\/bin\/pest .*$/m', $recipe[1] ?? '', $lines);

        return $lines[0][$index] ?? '';
    }

    /** The line's options from `vendor/bin/pest` on, sorted, without the trailing `&& \` or `; \`. */
    private static function flags(string $line): string
    {
        $options = \preg_split('/\s+/', \mb_trim((string) \preg_replace('/^.*vendor\/bin\/pest |\s*(&&|;)?\s*\\\\$/', '', $line)));
        \sort($options);

        return ' ' . \implode(' ', $options);
    }
}
