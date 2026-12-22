<?php

declare(strict_types=1);

namespace App\DevTools\GitHooks;

final class PestPrePushHook extends AbstractProcessHook
{
    public function getName(): string
    {
        return 'Pest Tests';
    }

    /**
     * @return list<string>
     */
    protected function getProcessCommand(): array
    {
        return ['make', 'test-changed'];
    }

    protected function getTimeout(): int
    {
        return HookTimeouts::PEST_SECONDS;
    }

    protected function getSuccessMessage(): string
    {
        return 'Changed-test step passed (Pest is skipped when no test file is selected; over 100, only the unique job assertion runs). CI runs the full suite.';
    }

    protected function getFailureMessage(): string
    {
        return 'Tests failed! Fix the failing tests before pushing.';
    }
}
