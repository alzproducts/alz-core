<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Inventory\ValueObjects;

use App\Domain\Inventory\Enums\ExtendedPropertyName;
use App\Domain\Inventory\ValueObjects\ExtendedPropertyWrite;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExtendedPropertyWrite::class)]
final class ExtendedPropertyWriteTest extends TestCase
{
    #[Test]
    public function it_resolves_a_known_property_name_from_its_linnworks_string(): void
    {
        $write = ExtendedPropertyWrite::fromString('is_in_sale', 'true');

        self::assertSame(ExtendedPropertyName::IsInSale, $write->name);
        self::assertSame('true', $write->value);
    }

    #[Test]
    public function it_rejects_an_unknown_property_name(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Unknown extended property name 'NotAProperty'");

        ExtendedPropertyWrite::fromString('NotAProperty', 'x');
    }

    #[Test]
    public function it_creates_from_an_enum_name(): void
    {
        $write = ExtendedPropertyWrite::create(ExtendedPropertyName::SellingPriceNet, '12.50');

        self::assertSame(ExtendedPropertyName::SellingPriceNet, $write->name);
        self::assertSame('12.50', $write->value);
    }
}
