<?php

declare(strict_types=1);

namespace App\DevTools\GitHooks;

use Closure;
use Igorsgm\GitHooks\Exceptions\HookFailException;
use Igorsgm\GitHooks\Git\Log;
use Override;
use Symfony\Component\Process\Exception\RuntimeException as ProcessRuntimeException;
use Symfony\Component\Process\Process;

/**
 * Pre-commit analyses only staged PHP files, so a change to these paths can break unchanged code without any local run seeing it.
 */
final class PHPStanPrePushHook extends AbstractProcessHook
{
    private const array TRIGGER_PATHS = [
        'composer.json',
        'composer.lock',
        'phpstan.neon',
        'phpstan-complexity-baseline.neon',
        'phpstan-custom-rules.neon',
        'phpstan',
    ];

    /**
     * @throws HookFailException
     * @throws ProcessRuntimeException
     */
    #[Override]
    public function handle(Log $log, Closure $next): mixed
    {
        if (! $this->branchChangesATriggerPath()) {
            $this->command->info('PHPStan skipped: no dependency or PHPStan config change. CI runs the full analysis.');

            return $next($log);
        }

        return parent::handle($log, $next);
    }

    public function getName(): string
    {
        return 'PHPStan';
    }

    /**
     * @return list<string>
     */
    protected function getProcessCommand(): array
    {
        return ['make', 'analyse'];
    }

    protected function getTimeout(): int
    {
        return HookTimeouts::PHPSTAN_SECONDS;
    }

    protected function getSuccessMessage(): string
    {
        return 'Full static analysis passed!';
    }

    protected function getFailureMessage(): string
    {
        return 'PHPStan found errors!';
    }

    /**
     * intentional: the range `bin/changed-tests` uses. The installed pre-push script does not hand git's pushed refs to the hooks.
     *
     * @throws HookFailException
     * @throws ProcessRuntimeException
     */
    private function branchChangesATriggerPath(): bool
    {
        $diff = new Process(['git', 'diff', '--name-only', 'origin/HEAD...HEAD', '--', ...self::TRIGGER_PATHS]);
        $diff->run();

        if (! $diff->isSuccessful()) {
            $this->command->error('PHPStan could not diff against origin/HEAD. Fix: git fetch origin, then git remote set-head origin --auto');
            $this->command->line($diff->getErrorOutput());

            throw new HookFailException($this->getName() . ' failed.');
        }

        return $diff->getOutput() !== '';
    }
}
