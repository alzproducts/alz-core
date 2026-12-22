<?php

declare(strict_types=1);

namespace Tests\Fixtures\AdvancedTests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Advanced\Runner\AbstractPropertyTestCase;
use Tests\Advanced\Runner\WholeNumber;

#[CoversNothing]
final class SlowProperties extends AbstractPropertyTestCase
{
    #[Test]
    public function a_property_that_outlasts_any_cap(): void
    {
        $this->property(static fn(int $number) => self::assertSame(0, \sleep(600), "case {$number}"), WholeNumber::between(0, 10_000));
    }
}
