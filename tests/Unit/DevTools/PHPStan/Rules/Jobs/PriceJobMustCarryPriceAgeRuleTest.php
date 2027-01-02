<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Jobs;

use App\DevTools\PHPStan\Rules\Jobs\PriceJobMustCarryPriceAgeRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * @extends RuleTestCase<PriceJobMustCarryPriceAgeRule>
 */
final class PriceJobMustCarryPriceAgeRuleTest extends RuleTestCase
{
    private const string MESSAGE = 'Job on RetryProfile::PriceWrite carries a price with neither the time of the change nor the earlier price.';

    private const string TIP = 'Take a DateTimeImmutable or an EarlierPrices from the code that queues the job, and leave a newer price alone in handle().';

    protected function getRule(): Rule
    {
        return new PriceJobMustCarryPriceAgeRule(self::createReflectionProvider());
    }

    #[Test]
    public function a_price_write_job_that_cannot_tell_its_price_is_old_is_refused(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/PriceJobMustCarryPriceAgeRule/Jobs.php'], [
            [self::MESSAGE, 34, self::TIP],
            [self::MESSAGE, 52, self::TIP],
            [self::MESSAGE, 70, self::TIP],
            [self::MESSAGE, 89, self::TIP],
            [self::MESSAGE, 107, self::TIP],
        ]);
    }
}
