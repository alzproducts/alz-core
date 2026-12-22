<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\MutationCanary;

use App\DevTools\MutationCanary\BoundaryCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(BoundaryCheck::class)]
final class BoundaryCheckTest extends TestCase
{
    // intentional: never add a zero case. `>= 0` passing here is the untested mutant `make mutate-canary` looks for.
    #[Test]
    public function numbers_away_from_the_boundary(): void
    {
        $this->assertTrue(BoundaryCheck::isPositive(5));
        $this->assertFalse(BoundaryCheck::isPositive(-5));
    }
}
