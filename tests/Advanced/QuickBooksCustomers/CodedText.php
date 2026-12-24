<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksCustomers;

/**
 * Names and address lines of one or two pieces, each decoded from whole numbers. Every letter's lower case is one letter.
 */
final class CodedText
{
    private const array PIECES = [
        'Jo',
        'Smith',
        "O'Brien",
        'OBrien',
        'Zoë',
        'Zoe',
        'ÉLAN Ltd',
        '7',
        '007',
        '1e3',
        '\\',
        "\\'",
        "'",
        '"',
        ',',
        "('a', 'b')",
        '&',
        '&amp;',
        '<b>',
        '%',
    ];

    public static function highest(): int
    {
        return self::highestOf(\count(self::PIECES));
    }

    public static function highestPiece(): int
    {
        return \count(self::PIECES) - 1;
    }

    /**
     * The highest code of a text made of so many pieces to choose from.
     */
    public static function highestOf(int $pieces): int
    {
        return $pieces * ($pieces + 1) - 1;
    }

    public static function of(int $code): string
    {
        return self::from(self::PIECES, $code);
    }

    /**
     * Names that share a few pieces, so that equal and nearly equal names meet often.
     *
     * @param list<int> $pieceCodes
     * @param list<int> $nameCodes
     *
     * @return list<string>
     */
    public static function names(array $pieceCodes, array $nameCodes): array
    {
        $pieces = \array_map(static fn(int $code): string => self::PIECES[$code] ?? '', $pieceCodes);

        return \array_map(static fn(int $code): string => self::from($pieces, $code), $nameCodes);
    }

    /**
     * @param list<string> $pieces
     */
    private static function from(array $pieces, int $code): string
    {
        $second = \intdiv($code, \count($pieces));

        return $pieces[$code % \count($pieces)] . ($second === 0 ? '' : ' ' . $pieces[$second - 1]);
    }
}
