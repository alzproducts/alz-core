<?php

declare(strict_types=1);

namespace Tests\Fixtures\AdvancedTests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Advanced\Runner\AbstractPropertyTestCase;
use Tests\Advanced\Runner\WholeNumber;

#[CoversNothing]
final class PlantedProperties extends AbstractPropertyTestCase
{
    #[Test]
    public function every_number_is_below_137(): void
    {
        $this->property(static fn(int $number) => self::assertLessThan(137, $number), WholeNumber::between(0, 10_000));
    }

    #[Test]
    public function every_number_is_whole(): void
    {
        $this->property(static fn(int $number) => self::assertSame(0, $number % 1), WholeNumber::between(0, 10_000));
    }
}
