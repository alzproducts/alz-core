<?php

declare(strict_types=1);

namespace Tests\Advanced\LostBasketDetails;

use App\Application\Checkout\DTOs\LoggedBasketDTO;
use App\Application\Checkout\DTOs\VatReliefDeclarationDTO;
use DateTimeImmutable;
use Eris\Generator;
use Eris\Generator\GeneratedValue;
use Eris\Generator\GeneratedValueOptions;
use Eris\Generator\GeneratedValueSingle;
use Eris\Random\RandomRange;

/**
 * The checkout details a logged basket holds. Each text comes as logged and as its words alone, which are null for a blank one.
 * Shrinks by clearing one detail at a time.
 *
 * @phpstan-type Text array{logged: string|null, words: string|null}
 * @phpstan-type Basket array{giftNote: Text, deliveryDate: string|null, eligible: bool|null, name: Text, condition: Text}
 *
 * @implements Generator<Basket>
 */
final readonly class BasketParts implements Generator
{
    private const array NO_TEXT = ['logged' => null, 'words' => null];

    /** The marker words are here too: only the ones in the order's comments count. */
    private const array WORDS = [
        'Ann Other', "Zoë O'Brien", 'Happy  birthday', "Love,\nMum", '0', 'null', 'x', '🎁', 'A gift for you', 'VAT relief', 'Delivery Date: 21-11-2031',
    ];

    /**
     * @param Basket $basket
     */
    public static function logged(array $basket, bool $fitsAnotherOrder): LoggedBasketDTO
    {
        return new LoggedBasketDTO(
            giftNote: $basket['giftNote']['logged'],
            deliveryDate: $basket['deliveryDate'] === null ? null : new DateTimeImmutable($basket['deliveryDate']),
            vatRelief: new VatReliefDeclarationDTO(
                eligible: $basket['eligible'],
                name: $basket['name']['logged'],
                condition: $basket['condition']['logged'],
            ),
            fitsAnotherOrder: $fitsAnotherOrder,
        );
    }

    /**
     * @return GeneratedValueSingle<Basket>
     */
    public function __invoke(mixed $size, RandomRange $rand): GeneratedValueSingle
    {
        return GeneratedValueSingle::fromJustValue([
            'giftNote' => self::text($rand),
            'deliveryDate' => $rand->rand(0, 1) === 0 ? null : \sprintf('20%02d-%02d-%02d', $rand->rand(20, 40), $rand->rand(1, 12), $rand->rand(1, 28)),
            'eligible' => match ($rand->rand(0, 4)) {
                0 => null,
                1 => false,
                default => true,
            },
            'name' => self::text($rand),
            'condition' => self::text($rand),
        ]);
    }

    /**
     * @param GeneratedValue<mixed> $element
     *
     * @return GeneratedValueOptions<Basket>
     */
    public function shrink(GeneratedValue $element): GeneratedValueOptions
    {
        /** @var Basket $basket */
        $basket = $element->unbox();
        $smaller = [
            [...$basket, 'giftNote' => self::NO_TEXT],
            [...$basket, 'deliveryDate' => null],
            [...$basket, 'eligible' => null],
            [...$basket, 'name' => self::NO_TEXT],
            [...$basket, 'condition' => self::NO_TEXT],
        ];

        // intentional: Eris skips an option that loosely equals the input, as null does false and '', so each carries its exact text.
        return new GeneratedValueOptions(\array_map(
            static fn(array $option): GeneratedValueSingle => GeneratedValueSingle::fromValueAndInput($option, \json_encode($option, JSON_THROW_ON_ERROR)),
            \array_values(\array_filter($smaller, static fn(array $option): bool => $option !== $basket)),
        ));
    }

    /**
     * @return Text
     */
    private static function text(RandomRange $rand): array
    {
        return match ($rand->rand(0, 5)) {
            0 => self::NO_TEXT,
            1 => ['logged' => '', 'words' => null],
            2 => ['logged' => \str_repeat(' ', $rand->rand(1, 3)), 'words' => null],
            default => self::spaced($rand, self::WORDS[$rand->rand(0, \count(self::WORDS) - 1)] ?? self::WORDS[0]),
        };
    }

    /**
     * @return Text
     */
    private static function spaced(RandomRange $rand, string $words): array
    {
        return ['logged' => \str_repeat(' ', $rand->rand(0, 2)) . $words . \str_repeat(' ', $rand->rand(0, 2)), 'words' => $words];
    }
}
