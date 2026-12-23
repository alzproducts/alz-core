<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Jobs;

use App\DevTools\PHPStan\Rules\Jobs\JobQueueSettingsRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * @extends RuleTestCase<JobQueueSettingsRule>
 */
final class JobQueueSettingsRuleTest extends RuleTestCase
{
    private const string TIP = 'For another retry window override retryWindowSeconds(); for a lock, skip or limiter override outerMiddleware() or innerMiddleware().';

    protected function getRule(): Rule
    {
        return new JobQueueSettingsRule();
    }

    #[Test]
    public function a_job_that_sets_its_own_retries_is_refused(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/JobQueueSettingsRule/Jobs.php'], [
            [self::refusal('$tries'), 26, self::TIP],
            [self::refusal('$maxExceptions'), 43, self::TIP],
            [self::refusal('$backoff'), 60, self::TIP],
            [self::refusal('$tries'), 77, self::TIP],
            [self::refusal('middleware()'), 97, self::TIP],
            [self::refusal('retryUntil()'), 117, self::TIP],
            ['Job must define the $timeout property.', 137],
        ]);
    }

    private static function refusal(string $member): string
    {
        return "Job must not declare {$member}: name a RetryProfile in retryProfile() and the vendors in vendors().";
    }
}
