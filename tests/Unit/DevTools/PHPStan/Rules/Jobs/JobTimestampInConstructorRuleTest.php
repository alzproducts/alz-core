<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Jobs;

use App\DevTools\PHPStan\Rules\Jobs\JobTimestampInConstructorRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<JobTimestampInConstructorRule>
 */
final class JobTimestampInConstructorRuleTest extends RuleTestCase
{
    private const string TIP = 'Compute the timestamp in handle(); the constructor runs at dispatch, not when the job runs.';

    protected function getRule(): Rule
    {
        return new JobTimestampInConstructorRule();
    }

    public function testErrorOnlyForClockReadsInAQueuedConstructor(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/JobTimestampInConstructorRule/Jobs.php'], [
            ['A queued class reads the clock in its constructor.', 19, self::TIP],
            ['A queued class reads the clock in its constructor.', 20, self::TIP],
        ]);
    }
}
