<?php

declare(strict_types=1);

namespace Tests\Advanced\ImageLayout;

use Eris\Generator;
use Eris\Generator\GeneratedValue;
use Eris\Generator\GeneratedValueOptions;
use Eris\Generator\GeneratedValueSingle;
use Eris\Random\RandomRange;
use LogicException;

/**
 * A product, one change to its pictures, and what else happens to it before it is read again. A picture's gap is how far its
 * position is above that of the picture before it, so a gap of 0 shares a position. Numbers that pick a picture or variation
 * wrap round. Shrinks by dropping or simplifying one part at a time.
 *
 * @phpstan-type Picture array{id: int, gap: int, altText: string|null}
 * @phpstan-type Step array{step: value-of<ShopStep>, which: int, to: int}
 * @phpstan-type ChangeCase array{
 *     pictures: non-empty-list<Picture>,
 *     variations: list<int|null>,
 *     change: value-of<ImageChange>,
 *     changed: int,
 *     newAltText: string|null,
 *     isOldStillListed: bool,
 *     steps: list<Step>,
 * }
 *
 * @implements Generator<ChangeCase>
 */
final readonly class ImageChangeCase implements Generator
{
    private const int HIGHEST_ID = 40;

    private const int MOST_PICTURES = 6;

    private const int MOST_VARIATIONS = 4;

    private const int MOST_STEPS = 4;

    private const int MOST_PLACES_PAST_THE_END = 2;

    private const int WIDEST_GAP = 3;

    private const int HIGHEST_POSITION = 12;

    private const array ALT_TEXTS = [null, '', '0', 'Oak chair', 'Chaise en chêne'];

    /**
     * @return GeneratedValueSingle<ChangeCase>
     */
    public function __invoke(mixed $size, RandomRange $rand): GeneratedValueSingle
    {
        $pictures = self::pictures($rand);

        return GeneratedValueSingle::fromJustValue([
            'pictures' => $pictures,
            'variations' => self::variations($rand, \count($pictures) + self::MOST_PLACES_PAST_THE_END),
            'change' => self::oneOf($rand, ImageChange::cases())->value,
            'changed' => $rand->rand(0, self::MOST_PICTURES - 1),
            'newAltText' => self::oneOf($rand, self::ALT_TEXTS),
            'isOldStillListed' => $rand->rand(0, 3) === 0,
            'steps' => self::steps($rand),
        ]);
    }

    /**
     * @param GeneratedValue<mixed> $element
     *
     * @return GeneratedValueOptions<ChangeCase>
     */
    public function shrink(GeneratedValue $element): GeneratedValueOptions
    {
        /** @var ChangeCase $case */
        $case = $element->unbox();

        $simpler = $case['isOldStillListed'] ? [[...$case, 'isOldStillListed' => false]] : [];
        if ($case['changed'] > 0) {
            $simpler[] = [...$case, 'changed' => $case['changed'] - 1];
        }
        foreach (\array_keys($case['steps']) as $place) {
            $simpler[] = [...$case, 'steps' => self::without($case['steps'], $place)];
        }
        foreach (\array_keys($case['variations']) as $place) {
            $simpler[] = [...$case, 'variations' => self::without($case['variations'], $place)];
        }
        foreach ($case['pictures'] as $place => $picture) {
            $others = self::without($case['pictures'], $place);
            if ($others !== []) {
                $simpler[] = [...$case, 'pictures' => $others];
            }
            if ($picture['gap'] > 0) {
                $simpler[] = [...$case, 'pictures' => \array_values(\array_replace($case['pictures'], [$place => [...$picture, 'gap' => $picture['gap'] - 1]]))];
            }
        }

        return new GeneratedValueOptions(\array_map(
            static fn(array $option): GeneratedValueSingle => GeneratedValueSingle::fromJustValue($option),
            $simpler,
        ));
    }

    /**
     * @return non-empty-list<Picture>
     */
    private static function pictures(RandomRange $rand): array
    {
        $smallestGap = $rand->rand(0, 1);
        $pictures = [self::picture($rand, $smallestGap, [])];
        for ($left = $rand->rand(0, self::MOST_PICTURES - 1); $left > 0; --$left) {
            $pictures[] = self::picture($rand, $smallestGap, \array_column($pictures, 'id'));
        }

        return $pictures;
    }

    /**
     * @param list<int> $usedIds
     *
     * @return Picture
     */
    private static function picture(RandomRange $rand, int $smallestGap, array $usedIds): array
    {
        do {
            $id = $rand->rand(1, self::HIGHEST_ID);
        } while (\in_array($id, $usedIds, true));

        return ['id' => $id, 'gap' => $rand->rand($smallestGap, self::WIDEST_GAP), 'altText' => self::oneOf($rand, self::ALT_TEXTS)];
    }

    /**
     * @return list<int|null>
     */
    private static function variations(RandomRange $rand, int $highestPlace): array
    {
        $places = [];
        for ($left = $rand->rand(0, self::MOST_VARIATIONS); $left > 0; --$left) {
            $place = $rand->rand(0, $highestPlace);
            $places[] = $place === 0 ? null : $place;
        }

        return $places;
    }

    /**
     * @return list<Step>
     */
    private static function steps(RandomRange $rand): array
    {
        $steps = [];
        for ($left = $rand->rand(0, self::MOST_STEPS); $left > 0; --$left) {
            $steps[] = [
                'step' => self::oneOf($rand, ShopStep::cases())->value,
                'which' => $rand->rand(0, self::MOST_PICTURES),
                'to' => $rand->rand(0, self::HIGHEST_POSITION),
            ];
        }

        return $steps;
    }

    /**
     * @template T
     *
     * @param non-empty-list<T> $options
     *
     * @return T
     */
    private static function oneOf(RandomRange $rand, array $options): mixed
    {
        $picked = $rand->rand(0, \count($options) - 1);

        return \array_key_exists($picked, $options) ? $options[$picked] : throw new LogicException('Picked past the last option');
    }

    /**
     * @template T
     *
     * @param list<T> $items
     *
     * @return list<T>
     */
    private static function without(array $items, int $place): array
    {
        return \array_values(\array_diff_key($items, [$place => true]));
    }
}
