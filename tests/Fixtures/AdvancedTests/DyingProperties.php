<?php

declare(strict_types=1);

namespace Tests\Fixtures\AdvancedTests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Advanced\Runner\AbstractPropertyTestCase;
use Tests\Advanced\Runner\WholeNumber;

#[CoversNothing]
final class DyingProperties extends AbstractPropertyTestCase
{
    #[Test]
    public function every_number_is_below_137(): void
    {
        $this->property(static fn(int $number) => self::assertLessThan(137, $number), WholeNumber::between(0, 10_000));
    }

    #[Test]
    public function every_number_kills_the_process(): void
    {
        $this->property(static fn(int $number) => \posix_kill((int) \getmypid(), SIGKILL), WholeNumber::between(0, 10_000));
    }
}
