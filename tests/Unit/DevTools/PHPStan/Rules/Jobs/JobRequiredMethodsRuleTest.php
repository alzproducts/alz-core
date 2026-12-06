<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Jobs;

use App\DevTools\PHPStan\Rules\Jobs\JobRequiredMethodsRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<JobRequiredMethodsRule>
 */
final class JobRequiredMethodsRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new JobRequiredMethodsRule();
    }

    public function testBackoffIsRequiredOnlyOfAJobThatRetries(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/JobRequiredMethodsRule/Jobs.php'], [
            ['Job must define a $backoff property or backoff() method for retry delay strategy.', 9],
            ['Job must define a $backoff property or backoff() method for retry delay strategy.', 23],
        ]);
    }
}
