<?php

declare(strict_types=1);

namespace Tests\Advanced\LostBasketDetails;

use DateTimeImmutable;
use Eris\Generator;
use Eris\Generator\GeneratedValue;
use Eris\Generator\GeneratedValueOptions;
use Eris\Generator\GeneratedValueSingle;
use Eris\Random\RandomRange;

/**
 * An order's comments in pieces: filler text, the word gift, the words vat relief and one delivery date line, each there or not
 * and in any order. Gift and vat relief count inside a longer word too, and only when spelled exactly, in any letter case. Every
 * piece says what it holds, so the pieces alone tell what the comments mean. Shrinks by dropping one piece at a time.
 *
 * Left out, as no document says what they mean: a delivery date label inside a longer word, two delivery date lines, a day on
 * the line after its label, and a second day on the line of a day that does not exist.
 *
 * @phpstan-type Piece array{before: string, text: string, holds: string, day: string|null}
 *
 * @implements Generator<list<Piece>>
 */
final readonly class CommentPieces implements Generator
{
    public const string FILLER = 'filler';

    public const string GIFT = 'gift';

    public const string VAT_RELIEF = 'vat relief';

    public const string DELIVERY_DATE = 'delivery date';

    private const int MOST_FILLERS = 3;

    private const int MOST_CHARACTERS = 8;

    /** Never empty, so no two pieces join into another word or a longer number. */
    private const array SEPARATORS = [' ', "\n", "\r\n", "\t", ', ', '. ', ' *> '];

    /** A text with a day in it starts a new line, so that day is never on the line of a delivery date. */
    private const array FILLER_TEXTS = [
        'gif', 'lift', 'present', 'VAT exempt', 'tax relief', 'Delivery Date to follow', 'Delivery 5pm', "\nDelivery: 21-11-2031",
        "\nInvoice Date: 21-11-2031", "\n21-11-2031", '07700 900123', '0', "Zoë's café", '🎁', '*>',
        'gif t', 'g ift', 'gi-ft', 'VAT-relief', 'VAT  relief', "VAT\nrelief", 'VATrelief', 'VAT relie f', 'V AT relief',
    ];

    private const array WORD_PARTS = ['re', 'non', 'non-', 's', 'ed', 'wrap', 'é', '0', '21'];

    /** No g, v or d: each marker starts with one of them, so these characters never spell a marker. */
    private const array FILLER_CHARACTERS = ['a', 'e', 'f', 'i', 'l', 'r', 't', 'T', 'é', '0', '1', '2', '9', '-', ':', '/', ' ', "\n"];

    /**
     * @param list<Piece> $pieces
     */
    public static function text(array $pieces): string
    {
        $text = '';
        foreach ($pieces as $index => $piece) {
            $text .= ($index === 0 ? '' : $piece['before']) . $piece['text'];
        }

        return $text;
    }

    /**
     * @param list<Piece> $pieces
     */
    public static function hold(array $pieces, string $marker): bool
    {
        return \in_array($marker, \array_column($pieces, 'holds'), true);
    }

    /**
     * @param list<Piece> $pieces
     */
    public static function day(array $pieces): ?string
    {
        return \array_find(\array_column($pieces, 'day'), static fn(?string $day): bool => $day !== null);
    }

    /**
     * @param list<Piece> $pieces
     *
     * @return list<Piece>
     */
    public static function withoutFiller(array $pieces): array
    {
        return \array_values(\array_filter($pieces, static fn(array $piece): bool => $piece['holds'] !== self::FILLER));
    }

    /**
     * @return GeneratedValueSingle<list<Piece>>
     */
    public function __invoke(mixed $size, RandomRange $rand): GeneratedValueSingle
    {
        $pieces = [];
        for ($left = $rand->rand(0, self::MOST_FILLERS); $left > 0; --$left) {
            $pieces[] = self::piece($rand, self::filler($rand), self::FILLER);
        }
        if ($rand->rand(0, 2) === 0) {
            $pieces = self::insert($rand, $pieces, self::marker($rand, 'Gift', self::GIFT));
        }
        if ($rand->rand(0, 2) === 0) {
            $pieces = self::insert($rand, $pieces, self::marker($rand, 'VAT relief', self::VAT_RELIEF));
        }
        if ($rand->rand(0, 2) > 0) {
            $pieces = self::insert($rand, $pieces, self::deliveryDate($rand));
        }

        return GeneratedValueSingle::fromJustValue($pieces);
    }

    /**
     * @param GeneratedValue<mixed> $element
     *
     * @return GeneratedValueOptions<list<Piece>>
     */
    public function shrink(GeneratedValue $element): GeneratedValueOptions
    {
        /** @var list<Piece> $pieces */
        $pieces = $element->unbox();

        return new GeneratedValueOptions(\array_map(
            static fn(int $index): GeneratedValueSingle => GeneratedValueSingle::fromJustValue(\array_values(\array_diff_key($pieces, [$index => true]))),
            \array_keys($pieces),
        ));
    }

    /**
     * @return Piece
     */
    private static function piece(RandomRange $rand, string $text, string $holds, ?string $day = null): array
    {
        return ['before' => self::oneOf($rand, self::SEPARATORS), 'text' => $text, 'holds' => $holds, 'day' => $day];
    }

    /**
     * @return Piece
     */
    private static function marker(RandomRange $rand, string $words, string $holds): array
    {
        $text = match ($rand->rand(0, 3)) {
            0 => self::oneOf($rand, self::WORD_PARTS) . $words,
            1 => $words . self::oneOf($rand, self::WORD_PARTS),
            2 => self::oneOf($rand, self::WORD_PARTS) . $words . self::oneOf($rand, self::WORD_PARTS),
            default => $words,
        };

        return self::piece($rand, self::inAnyCase($rand, $text), $holds);
    }

    /**
     * @param list<Piece> $pieces
     * @param Piece $piece
     *
     * @return list<Piece>
     */
    private static function insert(RandomRange $rand, array $pieces, array $piece): array
    {
        $place = $rand->rand(0, \count($pieces));

        return [...\array_slice($pieces, 0, $place), $piece, ...\array_slice($pieces, $place)];
    }

    private static function filler(RandomRange $rand): string
    {
        if ($rand->rand(0, 1) === 0) {
            return self::inAnyCase($rand, self::oneOf($rand, self::FILLER_TEXTS));
        }

        $text = '';
        for ($left = $rand->rand(1, self::MOST_CHARACTERS); $left > 0; --$left) {
            $text .= self::oneOf($rand, self::FILLER_CHARACTERS);
        }

        return $text;
    }

    /**
     * @return Piece
     */
    private static function deliveryDate(RandomRange $rand): array
    {
        $label = self::inAnyCase($rand, 'Delivery Date:') . \str_repeat(' ', $rand->rand(0, 3));
        $day = self::realDay($rand);
        $written = $day->format('d-m-Y');

        return match ($rand->rand(0, 3)) {
            0 => self::piece($rand, $label . self::missingDay($rand, $day), self::DELIVERY_DATE),
            1 => self::piece($rand, $label . $written . $rand->rand(0, 9), self::DELIVERY_DATE),
            default => self::piece($rand, $label . $written, self::DELIVERY_DATE, $day->format('Y-m-d')),
        };
    }

    /** One day in four is the last of its month, where a leap year shows. */
    private static function realDay(RandomRange $rand): DateTimeImmutable
    {
        $firstOfMonth = new DateTimeImmutable('2000-01-01')->modify("+{$rand->rand(0, 1800)} months");
        $lastDay = (int) $firstOfMonth->format('t');
        $day = $rand->rand(0, 3) === 0 ? $lastDay : $rand->rand(1, $lastDay);

        return $firstOfMonth->modify('+' . ($day - 1) . ' days');
    }

    private static function missingDay(RandomRange $rand, DateTimeImmutable $near): string
    {
        $daysInMonth = (int) $near->format('t');

        return match ($rand->rand(0, 4)) {
            0 => '00' . $near->format('-m-Y'),
            1 => $near->format('d-') . '00' . $near->format('-Y'),
            2 => $near->format('d-') . $rand->rand(13, 99) . $near->format('-Y'),
            3 => $rand->rand($daysInMonth + 1, 99) . $near->format('-m-Y'),
            default => ($daysInMonth + 1) . $near->format('-m-Y'),
        };
    }

    private static function inAnyCase(RandomRange $rand, string $words): string
    {
        return match ($rand->rand(0, 3)) {
            0 => $words,
            1 => \mb_strtoupper($words),
            2 => \mb_strtolower($words),
            default => \implode('', \array_map(
                static fn(string $letter): string => $rand->rand(0, 1) === 0 ? \mb_strtoupper($letter) : \mb_strtolower($letter),
                \mb_str_split($words),
            )),
        };
    }

    /**
     * @param non-empty-list<string> $choices
     */
    private static function oneOf(RandomRange $rand, array $choices): string
    {
        return $choices[$rand->rand(0, \count($choices) - 1)] ?? $choices[0];
    }
}
