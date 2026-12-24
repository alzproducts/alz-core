<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\Product\Enums;

use App\Domain\Catalog\Product\Enums\AvailabilityFilterValue;
use App\Domain\Exceptions\Data\InvalidEnumValueException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AvailabilityFilterValue::class)]
final class AvailabilityFilterValueTest extends TestCase
{
    #[Test]
    public function available_case_uses_the_shopwired_value(): void
    {
        self::assertSame('Available', AvailabilityFilterValue::Available->value);
    }

    #[Test]
    public function from_string_returns_case_for_known_value(): void
    {
        self::assertSame(
            AvailabilityFilterValue::Available,
            AvailabilityFilterValue::fromString('Available'),
        );
    }

    #[Test]
    public function from_string_throws_for_unknown_value(): void
    {
        $this->expectException(InvalidEnumValueException::class);

        AvailabilityFilterValue::fromString('Unavailable');
    }

    #[Test]
    public function from_json_array_parses_single_value(): void
    {
        self::assertSame(
            [AvailabilityFilterValue::Available],
            AvailabilityFilterValue::fromJsonArray('["Available"]'),
        );
    }

    #[Test]
    public function from_json_array_returns_empty_list_for_empty_json_array(): void
    {
        self::assertSame([], AvailabilityFilterValue::fromJsonArray('[]'));
    }

    #[Test]
    public function from_json_array_throws_for_non_array_json(): void
    {
        $this->expectException(InvalidEnumValueException::class);

        AvailabilityFilterValue::fromJsonArray('"Available"');
    }

    #[Test]
    public function from_json_array_throws_for_malformed_json(): void
    {
        $this->expectException(InvalidEnumValueException::class);

        AvailabilityFilterValue::fromJsonArray('not json');
    }

    #[Test]
    public function from_json_array_throws_for_non_string_element(): void
    {
        $this->expectException(InvalidEnumValueException::class);

        AvailabilityFilterValue::fromJsonArray('[42]');
    }

    #[Test]
    public function from_json_array_throws_for_unknown_string_element(): void
    {
        $this->expectException(InvalidEnumValueException::class);

        AvailabilityFilterValue::fromJsonArray('["Unavailable"]');
    }
}
