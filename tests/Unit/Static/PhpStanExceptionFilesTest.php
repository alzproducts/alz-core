<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Tests\Unit\Static\Support\GitHooksInstalledCheck;
use Tests\Unit\Static\Support\TrackedFiles;
use Tests\Unit\Static\Support\TwoBranchMerge;

#[CoversNothing]
#[Group('repo-static')]
final class PhpStanExceptionFilesTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../..';

    #[Test]
    public function two_new_phpstan_exceptions_merge_cleanly(): void
    {
        $repo = new TwoBranchMerge([
            'phpstan.neon' => "includes:\n    - phpstan/exceptions.php\nparameters:\n    level: 0\n    paths: [src]\n    tmpDir: tmp\n",
            'phpstan/exceptions.php' => (string) \file_get_contents(self::ROOT . '/phpstan/exceptions.php'),
            'src/first.php' => "<?php\n\nmissing_first();\n",
            'src/second.php' => "<?php\n\nmissing_second();\n",
        ]);

        try {
            $before = self::phpstan($repo->root, 'analyse', '--no-progress', '--error-format=raw');
            $merged = $repo->merge(
                ['phpstan/exceptions/function.notFound.first.neon' => self::exception('first')],
                ['phpstan/exceptions/function.notFound.second.neon' => self::exception('second')],
            );
            $after = self::phpstan($repo->root, 'analyse', '--no-progress', '--error-format=raw');
        } finally {
            $repo->remove();
        }

        self::assertStringContainsString('missing_first', $before->getOutput());
        self::assertStringContainsString('missing_second', $before->getOutput());
        self::assertTrue($merged);
        self::assertSame(0, $after->getExitCode(), $after->getOutput() . $after->getErrorOutput());
    }

    #[Test]
    public function the_review_copy_keeps_no_custom_rule_exception(): void
    {
        $copy = \sys_get_temp_dir() . '/review-copy-' . \bin2hex(\random_bytes(6));
        \mkdir($copy);

        try {
            new Process(['tar', '-xf', '-', '-C', $copy], input: self::trackedFilesArchive())->mustRun();
            new Process([self::ROOT . '/bin/prepare-external-review', $copy], env: GitHooksInstalledCheck::cleanGitEnv())->mustRun();
            \symlink((string) \realpath(self::ROOT . '/vendor'), $copy . '/vendor');
            $kept = self::exceptions($copy);
        } finally {
            new Process(['rm', '-rf', $copy])->mustRun();
        }

        $inRepo = self::exceptions(self::ROOT);
        self::assertNotSame([], \array_filter($inRepo, self::isForACustomRule(...)));
        self::assertSame([], \array_values(\array_filter($kept, self::isForACustomRule(...))));
        self::assertNotSame([], $kept);
    }

    private static function exception(string $name): string
    {
        return "# Planted.\nparameters:\n    ignoreErrors:\n        -\n            identifier: function.notFound\n            path: ../../src/{$name}.php\n";
    }

    private static function trackedFilesArchive(): string
    {
        $paths = \implode("\0", TrackedFiles::list(self::ROOT, '.'));

        return new Process(['tar', '-cf', '-', '--null', '-T', '-'], self::ROOT, input: $paths)->mustRun()->getOutput();
    }

    /**
     * @return list<string> each exception PHPStan applies, as JSON
     */
    private static function exceptions(string $root): array
    {
        $dump = self::phpstan($root, 'dump-parameters', '--json');
        /** @var array{ignoreErrors: list<string|array<string, mixed>>} $parameters */
        $parameters = \json_decode($dump->getOutput(), true, flags: JSON_THROW_ON_ERROR);

        return \array_map(static fn(string|array $exception): string => \json_encode($exception, JSON_THROW_ON_ERROR), $parameters['ignoreErrors']);
    }

    private static function isForACustomRule(string $exception): bool
    {
        return \str_contains($exception, '"alz.');
    }

    private static function phpstan(string $directory, string ...$arguments): Process
    {
        $process = new Process([PHP_BINARY, '-d', 'xdebug.mode=off', (string) \realpath(self::ROOT . '/vendor/bin/phpstan'), ...$arguments], $directory, timeout: 120);
        $process->run();

        return $process;
    }
}
