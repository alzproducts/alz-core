<?php

declare(strict_types=1);

namespace Tests\Advanced\Catalog;

use App\Domain\Catalog\Product\ValueObjects\Gtin;
use App\Domain\Exceptions\Data\InvalidGtinException;
use Eris\Generators;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Advanced\Runner\AbstractPropertyTestCase;
use Tests\Advanced\Runner\WholeNumber;

#[CoversNothing]
final class GtinProperties extends AbstractPropertyTestCase
{
    #[Test]
    public function from_string_and_try_from_string_agree(): void
    {
        $this->property(
            self::assertBothAgree(...),
            Generators::oneOf(
                Generators::string(),
                Generators::elements('', ' ', '-', "\n", "4006381333931\n", "\u{00A0}4006381333931", '٤٠٠٦٣٨١٣٣٣٩٣١'),
            ),
        );
    }

    #[Test]
    public function from_string_and_try_from_string_agree_on_spaced_digits(): void
    {
        $this->property(
            static function (int $number, int $length, string $separator, int $position): void {
                $digits = \mb_substr(\mb_str_pad((string) $number, 14, '0', STR_PAD_LEFT), 0, $length);

                self::assertBothAgree(\substr_replace($digits, $separator, $position, 0));
            },
            WholeNumber::between(0, 99_999_999_999_999),
            WholeNumber::between(6, 14),
            Generators::elements('', ' ', '-', '--', ' - ', "\t"),
            WholeNumber::between(0, 14),
        );
    }

    #[Test]
    public function exactly_one_check_digit_is_valid(): void
    {
        $this->property(
            static function (int $body, int $length): void {
                $digits = \mb_substr(\mb_str_pad((string) $body, 13, '0', STR_PAD_LEFT), 1 - $length);
                $valid = \array_filter(\range(0, 9), static fn(int $check): bool => Gtin::tryFromString($digits . $check) !== null);

                self::assertSame([self::checkDigit($digits)], \array_values($valid));
            },
            WholeNumber::between(0, 9_999_999_999_999),
            Generators::elements(8, 12, 13, 14),
        );
    }

    /**
     * The GS1 rule: the check digit brings the sum to a multiple of ten, weighting by three every other digit from the right.
     */
    private static function checkDigit(string $digits): int
    {
        $sum = 0;
        foreach (\mb_str_split(\strrev($digits)) as $index => $digit) {
            $sum += (int) $digit * ($index % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10;
    }

    private static function assertBothAgree(string $text): void
    {
        self::assertSame(self::fromStringOrNull($text), Gtin::tryFromString($text)?->value);
    }

    private static function fromStringOrNull(string $text): ?string
    {
        try {
            return Gtin::fromString($text)->value;
        } catch (InvalidGtinException) {
            return null;
        }
    }
}
