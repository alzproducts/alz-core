<?php

declare(strict_types=1);

namespace Tests\Advanced\ImageUploads;

use Eris\Generator;
use Eris\Generator\GeneratedValue;
use Eris\Generator\GeneratedValueOptions;
use Eris\Generator\GeneratedValueSingle;
use Eris\Random\RandomRange;

/**
 * The upload runs of a product's images in order. Shrinks by dropping one step or one fault at a time.
 *
 * @phpstan-type Step array{image: int, newCopySize: int|null, staffAddImage: bool, secondsBefore: int, faults: array<string, string>}
 *
 * @implements Generator<list<Step>>
 */
final readonly class UploadStepList implements Generator
{
    private const int MOST_STEPS = 8;

    /** One kind of call in this many goes wrong, so a run often gets as far as the add before it stops. */
    private const int CALLS_FOR_EACH_FAULT = 9;

    /**
     * Within the placeholder's life, within the minute a retry must wait, past it, and past a deleted image's stay on the list.
     * No sum lies just under a minute, where the real second that a run takes could change its outcome.
     */
    private const array WAITS = [5, 30, 90, 300];

    /**
     * @return GeneratedValueSingle<list<Step>>
     */
    public function __invoke(mixed $size, RandomRange $rand): GeneratedValueSingle
    {
        $steps = [];
        for ($left = $rand->rand(1, self::MOST_STEPS); $left > 0; --$left) {
            $steps[] = self::step($rand);
        }

        return GeneratedValueSingle::fromJustValue($steps);
    }

    /**
     * @param GeneratedValue<mixed> $element
     *
     * @return GeneratedValueOptions<list<Step>>
     */
    public function shrink(GeneratedValue $element): GeneratedValueOptions
    {
        /** @var list<Step> $steps */
        $steps = $element->unbox();

        $shorter = [];
        $simpler = [];
        foreach ($steps as $place => $step) {
            $shorter[] = \array_values(\array_diff_key($steps, [$place => true]));
            if ($step['staffAddImage']) {
                $simpler[] = \array_values(\array_replace($steps, [$place => [...$step, 'staffAddImage' => false]]));
            }
            foreach (\array_keys($step['faults']) as $call) {
                $faults = \array_diff_key($step['faults'], [$call => true]);
                $simpler[] = \array_values(\array_replace($steps, [$place => [...$step, 'faults' => $faults]]));
            }
        }

        return new GeneratedValueOptions(\array_map(
            static fn(array $option): GeneratedValueSingle => GeneratedValueSingle::fromJustValue($option),
            [...$shorter, ...$simpler],
        ));
    }

    /**
     * @return Step
     */
    private static function step(RandomRange $rand): array
    {
        return [
            'image' => $rand->rand(0, UploadHistory::IMAGES - 1),
            'newCopySize' => $rand->rand(1, 2) === 1 ? $rand->rand(0, \count(ShopCopy::SIZES) - 1) : null,
            'staffAddImage' => $rand->rand(1, 6) === 1,
            'secondsBefore' => self::WAITS[$rand->rand(0, \count(self::WAITS) - 1)] ?? 0,
            'faults' => self::faults($rand),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function faults(RandomRange $rand): array
    {
        $faults = [];
        foreach (UploadCall::cases() as $call) {
            if ($rand->rand(1, self::CALLS_FOR_EACH_FAULT) === 1) {
                $possible = $call->possibleFaults();
                $fault = $possible[$rand->rand(0, \count($possible) - 1)] ?? $possible[0];
                $faults[$call->value] = $fault->value;
            }
        }

        return $faults;
    }
}
