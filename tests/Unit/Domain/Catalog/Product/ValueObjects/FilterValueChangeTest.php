<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\Product\ValueObjects;

use App\Domain\Catalog\Product\ValueObjects\FilterValueChange;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(FilterValueChange::class)]
final class FilterValueChangeTest extends TestCase
{
    #[Test]
    public function adding_a_value_keeps_the_other_values_in_the_slot(): void
    {
        self::assertSame(
            ['Bundle', 'Clearance', 'On Sale'],
            FilterValueChange::add('On Sale')->applyTo(['Bundle', 'Clearance']),
        );
    }

    #[Test]
    public function adding_a_value_replaces_the_same_value_in_another_letter_case(): void
    {
        self::assertSame(
            ['Bundle', 'On Sale'],
            FilterValueChange::add('On Sale')->applyTo(['On sale', 'Bundle']),
        );
    }

    #[Test]
    public function removing_a_value_ignores_letter_case_and_keeps_the_others_as_a_list(): void
    {
        self::assertSame(
            ['Bundle', 'Clearance'],
            FilterValueChange::remove('On Sale')->applyTo(['on sale', 'Bundle', 'Clearance']),
        );
    }
}
