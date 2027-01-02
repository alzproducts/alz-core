<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\Product\ValueObjects;

use App\Domain\Catalog\Product\ValueObjects\Gtin;
use App\Domain\Exceptions\Data\InvalidGtinException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Gtin::class)]
final class GtinTest extends TestCase
{
    /**
     * @param non-empty-string $gtin
     */
    #[Test]
    #[DataProvider('validGtinProvider')]
    public function it_creates_valid_gtin_from_string(string $gtin, string $description): void
    {
        $result = Gtin::fromString($gtin);

        self::assertSame($gtin, $result->value, "Failed for: {$description}");
        self::assertSame($gtin, (string) $result, 'String conversion should return raw value');
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function validGtinProvider(): array
    {
        return [
            'GTIN-8: Generic product' => ['12345670', 'Check digit 0'],
            'GTIN-8: Calculated example' => ['96385074', 'Check digit 4'],

            'GTIN-12: US format' => ['012345678905', 'Standard UPC-A'],
            'GTIN-12: Amazon product' => ['885909950805', 'Apple iPhone charger'],

            'GTIN-13: European product' => ['4006381333931', 'German product'],
            'GTIN-13: UK product' => ['5060033774243', 'UK format'],
            'GTIN-13: Book ISBN-13' => ['9780201633610', 'Design Patterns book'],

            'GTIN-14: Case/pallet code' => ['10012345678902', 'Logistics unit'],
        ];
    }

    #[Test]
    public function it_normalizes_whitespace_and_dashes(): void
    {
        $inputWithSpaces = '978 0 201 63361 0';
        $inputWithDashes = '978-0-201-63361-0';
        $expected = '9780201633610';

        $fromSpaces = Gtin::fromString($inputWithSpaces);
        $fromDashes = Gtin::fromString($inputWithDashes);

        self::assertSame($expected, $fromSpaces->value, 'Should normalize spaces');
        self::assertSame($expected, $fromDashes->value, 'Should normalize dashes');
    }

    /**
     * @param non-empty-string $invalidGtin
     */
    #[Test]
    #[DataProvider('invalidFormatProvider')]
    public function it_rejects_invalid_formats(string $invalidGtin, string $expectedReason): void
    {
        $this->expectException(InvalidGtinException::class);
        $this->expectExceptionMessage('Invalid GTIN');

        Gtin::fromString($invalidGtin);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function invalidFormatProvider(): array
    {
        return [
            'Contains letters' => ['ABC12345678', 'must contain only digits'],
            'Contains special chars' => ['123#456$789', 'must contain only digits'],
            'Too short (7 digits)' => ['1234567', 'must be 8/12/13/14 digits'],
            'Wrong length (9 digits)' => ['123456789', 'must be 8/12/13/14 digits'],
            'Wrong length (10 digits)' => ['1234567890', 'must be 8/12/13/14 digits'],
            'Wrong length (11 digits)' => ['12345678901', 'must be 8/12/13/14 digits'],
            'Too long (15 digits)' => ['123456789012345', 'must be 8/12/13/14 digits'],
        ];
    }

    /**
     * @param non-empty-string $gtinWithBadCheckDigit
     */
    #[Test]
    #[DataProvider('invalidCheckDigitProvider')]
    public function it_rejects_invalid_check_digits(string $gtinWithBadCheckDigit, int $correctCheckDigit): void
    {
        $this->expectException(InvalidGtinException::class);
        $this->expectExceptionMessage('Invalid GTIN');

        Gtin::fromString($gtinWithBadCheckDigit);
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function invalidCheckDigitProvider(): array
    {
        return [
            'GTIN-8: Check digit 1 instead of 0' => ['12345671', 0],
            'GTIN-8: Check digit 9 instead of 0' => ['12345679', 0],

            'GTIN-13: Check digit 1 instead of 0' => ['9780201633611', 0],
            'GTIN-13: Check digit 5 instead of 0' => ['9780201633615', 0],

            'GTIN-12: Check digit 0 instead of 5' => ['012345678900', 5],
        ];
    }

    #[Test]
    public function it_validates_check_digit_algorithm_with_known_calculation(): void
    {
        $gtin = Gtin::fromString('4006381333931');

        self::assertSame('4006381333931', $gtin->value);
    }

    #[Test]
    public function it_creates_from_trusted_without_validation(): void
    {
        $invalidButTrusted = '12345679';

        $gtin = Gtin::fromTrusted($invalidButTrusted);

        self::assertSame($invalidButTrusted, $gtin->value);
    }

    #[Test]
    public function from_trusted_and_from_string_agree_on_a_valid_gtin(): void
    {
        $validGtin = '9780201633610';

        $validated = Gtin::fromString($validGtin);
        $trusted = Gtin::fromTrusted($validGtin);

        self::assertSame($validated->value, $trusted->value);
    }

    #[Test]
    public function it_handles_gtin_with_leading_zeros(): void
    {
        $gtin = Gtin::fromString('012345678905');

        self::assertSame('012345678905', $gtin->value);
        self::assertSame(12, \mb_strlen($gtin->value));
    }

    #[Test]
    public function it_rejects_empty_string(): void
    {
        $this->expectException(InvalidGtinException::class);
        $this->expectExceptionMessage('Invalid GTIN');

        Gtin::fromString('');
    }

    #[Test]
    public function it_rejects_whitespace_only(): void
    {
        $this->expectException(InvalidGtinException::class);
        $this->expectExceptionMessage('Invalid GTIN');

        Gtin::fromString('   ');
    }

    #[Test]
    public function try_from_string_returns_null_for_null(): void
    {
        self::assertNull(Gtin::tryFromString(null));
    }

    #[Test]
    #[DataProvider('emptyInputProvider')]
    public function try_from_string_returns_null_for_empty_or_whitespace(string $value): void
    {
        self::assertNull(Gtin::tryFromString($value));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function emptyInputProvider(): array
    {
        return [
            'empty' => [''],
            'single space' => [' '],
            'multiple spaces' => ['     '],
            'tabs' => ["\t\t"],
        ];
    }

    /**
     * @param non-empty-string $value
     */
    #[Test]
    #[DataProvider('validGtinProvider')]
    public function try_from_string_returns_gtin_for_valid_input(string $value, string $description): void
    {
        $gtin = Gtin::tryFromString($value);

        self::assertInstanceOf(Gtin::class, $gtin, "Failed for: {$description}");
        self::assertSame($value, $gtin->value);
    }

    #[Test]
    public function try_from_string_normalizes_dashes_and_whitespace(): void
    {
        $gtin = Gtin::tryFromString('978-0-201-63361-0');

        self::assertInstanceOf(Gtin::class, $gtin);
        self::assertSame('9780201633610', $gtin->value);
    }

    #[Test]
    #[DataProvider('tryFromStringInvalidProvider')]
    public function try_from_string_returns_null_for_invalid_input(?string $value): void
    {
        self::assertNull(Gtin::tryFromString($value));
    }

    /**
     * @return array<string, array{0: ?string}>
     */
    public static function tryFromStringInvalidProvider(): array
    {
        return [
            'letters' => ['ABC12345678'],
            'letters of a valid length' => ['ABCDEFGH'],
            'wrong length 9' => ['123456789'],
            'wrong length 10' => ['1234567890'],
            'too long' => ['123456789012345'],
            'bad check digit GTIN-8' => ['12345671'],
            'bad check digit GTIN-13' => ['9780201633611'],
        ];
    }

    #[Test]
    #[DataProvider('checkDigitAlgorithmProvider')]
    public function check_digit_algorithm_accepts_known_correct_values(string $gtin): void
    {
        $result = Gtin::fromString($gtin);

        self::assertSame($gtin, $result->value);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function checkDigitAlgorithmProvider(): array
    {
        return [
            'GTIN-8 ends in 0' => ['12345670'],
            'GTIN-8 ends in 4' => ['96385074'],
            'GTIN-12 with leading zeros' => ['012345678905'],
            'GTIN-13 ISBN' => ['9780201633610'],
            'GTIN-14 logistics' => ['10012345678902'],
        ];
    }

    #[Test]
    public function normalization_preserves_internal_value_after_dash_strip(): void
    {
        $gtin = Gtin::fromString('978-0-201-63361-0');

        self::assertSame('9780201633610', $gtin->value);
        self::assertSame(13, \mb_strlen($gtin->value));
    }

    #[Test]
    public function trusted_value_is_used_verbatim_without_normalization(): void
    {
        $gtin = Gtin::fromTrusted('9780201633610');

        self::assertSame('9780201633610', $gtin->value);
        self::assertSame('9780201633610', (string) $gtin);
    }

    #[Test]
    public function from_trusted_does_not_normalize_or_strip_dashes(): void
    {
        $gtin = Gtin::fromTrusted('978-0-201-63361-0');

        self::assertSame('978-0-201-63361-0', $gtin->value);
    }
}
