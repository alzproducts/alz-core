<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\Product\ValueObjects;

use App\Domain\Catalog\Product\Enums\SaleCustomField;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Catalog\Product\ValueObjects\SaleStateCorrection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SaleStateCorrection::class)]
final class SaleStateCorrectionTest extends TestCase
{
    #[Test]
    public function a_correction_with_nothing_to_write_is_empty(): void
    {
        self::assertTrue(new SaleStateCorrection(null, [], null, false)->isEmpty());
    }

    /** @return iterable<string, array{SaleStateCorrection}> */
    public static function oneThingToWrite(): iterable
    {
        yield 'an emptied category list' => [new SaleStateCorrection([], [], null, false)];
        yield 'a sale field' => [new SaleStateCorrection(null, [SaleCustomField::Reason->value => ''], null, false)];
        yield 'missing settings' => [new SaleStateCorrection(null, [], new SaleSettings(saleReason: 'Clearance'), false)];
        yield 'settings left over' => [new SaleStateCorrection(null, [], null, true)];
    }

    #[Test]
    #[DataProvider('oneThingToWrite')]
    public function a_correction_with_one_thing_to_write_is_not_empty(SaleStateCorrection $correction): void
    {
        self::assertFalse($correction->isEmpty());
    }
}
