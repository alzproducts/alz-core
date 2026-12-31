<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

use Symfony\Component\Process\Process;

/**
 * A throwaway git repo in which two branches each add files, then merge.
 */
final readonly class TwoBranchMerge
{
    public string $root;

    /**
     * @param array<string, string> $files contents by path, committed before the branches part
     */
    public function __construct(array $files)
    {
        $this->root = \sys_get_temp_dir() . '/two-branch-merge-' . \bin2hex(\random_bytes(6));
        \mkdir($this->root);
        $this->git('init', '--quiet', '--initial-branch=trunk');
        $this->commit($files);
    }

    /**
     * @param array<string, string> $ours
     * @param array<string, string> $theirs
     *
     * @return bool whether git merged them with no conflict
     */
    public function merge(array $ours, array $theirs): bool
    {
        $this->git('checkout', '--quiet', '-b', 'theirs');
        $this->commit($theirs);
        $this->git('checkout', '--quiet', 'trunk');
        $this->commit($ours);

        return $this->process('merge', '--quiet', '--no-edit', 'theirs')->run() === 0;
    }

    public function remove(): void
    {
        new Process(['rm', '-rf', $this->root])->mustRun();
    }

    /**
     * @param array<string, string> $files
     */
    private function commit(array $files): void
    {
        foreach ($files as $path => $contents) {
            $file = $this->root . '/' . $path;
            if (! \is_dir(\dirname($file))) {
                \mkdir(\dirname($file), 0o777, true);
            }
            \file_put_contents($file, $contents);
        }
        $this->git('add', '--all');
        $this->git('commit', '--quiet', '-m', 'files');
    }

    private function git(string ...$arguments): void
    {
        $this->process(...$arguments)->mustRun();
    }

    private function process(string ...$arguments): Process
    {
        return new Process(
            ['git', '-c', 'user.email=test@example.invalid', '-c', 'user.name=Test', '-c', 'commit.gpgsign=false', '-c', 'core.hooksPath=/dev/null', ...$arguments],
            $this->root,
            GitHooksInstalledCheck::cleanGitEnv(),
        );
    }
}
