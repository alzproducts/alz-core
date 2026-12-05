<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

/**
 * The dev-image CI job has no .git and excludes the repo-static group, so a test that reads git, directly or
 * through a helper that does, must carry #[Group('repo-static')].
 */
#[CoversNothing]
final class GitReadingTestsGroupTest extends TestCase
{
    private const string TESTS_DIR = __DIR__ . '/../..';

    private const string GIT_CALL = '/TrackedFiles::|[\'"]git[\'"\s]|\bgit (ls-files|rev-parse|log|show|diff|worktree)\b/';

    #[Test]
    public function every_test_that_reads_git_is_in_the_repo_static_group(): void
    {
        $helpers = $this->gitReadingHelpers();
        $missing = [];

        foreach ($this->phpFiles() as $path => $source) {
            if (! \str_ends_with($path, 'Test.php') || \str_contains($source, "#[Group('repo-static')]")) {
                continue;
            }
            if ($this->readsGit($source, $helpers)) {
                $missing[] = $path;
            }
        }

        $this->assertSame([], $missing, "Add #[Group('repo-static')] to these tests, which read git.");
    }

    #[Test]
    public function the_scan_sees_the_known_git_reading_helpers(): void
    {
        $this->assertContains('TrackedFiles', $this->gitReadingHelpers());
    }

    /** @return list<string> short class names of non-test helpers that read git */
    private function gitReadingHelpers(): array
    {
        $helpers = [];
        foreach ($this->phpFiles() as $path => $source) {
            if (! \str_ends_with($path, 'Test.php') && \preg_match(self::GIT_CALL, $source) === 1) {
                $helpers[] = \basename($path, '.php');
            }
        }
        $helpers[] = 'TrackedFiles';

        return \array_values(\array_unique($helpers));
    }

    /** @param list<string> $helpers */
    private function readsGit(string $source, array $helpers): bool
    {
        if (\preg_match(self::GIT_CALL, $source) === 1) {
            return true;
        }
        foreach ($helpers as $helper) {
            if (\preg_match('/\b' . \preg_quote($helper, '/') . '\b/', $source) === 1) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, string> source by path relative to tests/ */
    private function phpFiles(): array
    {
        $root = (string) \realpath(self::TESTS_DIR);
        $files = [];
        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            $path = \mb_substr($file->getPathname(), \mb_strlen($root) + 1);
            if ($file->getExtension() !== 'php' || \str_starts_with($path, 'Fixtures/') || $path === 'Unit/Static/GitReadingTestsGroupTest.php') {
                continue;
            }
            $files[$path] = (string) \file_get_contents($file->getPathname());
        }

        return $files;
    }
}
