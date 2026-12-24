<?php

declare(strict_types=1);

namespace Tests\Advanced\SkuRename;

use Eris\Generator;
use Eris\Generator\GeneratedValue;
use Eris\Generator\GeneratedValueOptions;
use Eris\Generator\GeneratedValueSingle;
use Eris\Random\RandomRange;
use Webmozart\Assert\Assert;

/**
 * The faults of a history as numbers, one for each call. Eris's own seq() shrinks by every combination of shrunk elements,
 * which runs out of memory; this one drops or clears one fault at a time.
 *
 * @implements Generator<list<int>>
 */
final readonly class FaultCodeList implements Generator
{
    private const int MOST_CALLS = 24;

    // intentional: a higher number than any fault has means no fault, so 1 call in 3 goes wrong and a history can
    // get past the Linnworks rename to a second fault.
    private const int HIGHEST_CODE = 17;

    /**
     * @return GeneratedValueSingle<list<int>>
     */
    public function __invoke(mixed $size, RandomRange $rand): GeneratedValueSingle
    {
        $codes = [];
        for ($left = $rand->rand(1, self::MOST_CALLS); $left > 0; --$left) {
            $codes[] = CallFault::tryFrom($rand->rand(0, self::HIGHEST_CODE))->value ?? CallFault::None->value;
        }

        return GeneratedValueSingle::fromJustValue($codes);
    }

    /**
     * @param GeneratedValue<mixed> $element
     *
     * @return GeneratedValueOptions<list<int>>
     */
    public function shrink(GeneratedValue $element): GeneratedValueOptions
    {
        $codes = $element->unbox();
        Assert::isList($codes);
        Assert::allInteger($codes);

        $shorter = [];
        $cleared = [];
        foreach ($codes as $index => $code) {
            $shorter[] = \array_values(\array_diff_key($codes, [$index => true]));
            if ($code !== CallFault::None->value) {
                $cleared[] = \array_values(\array_replace($codes, [$index => CallFault::None->value]));
            }
        }

        return new GeneratedValueOptions(\array_map(
            static fn(array $option): GeneratedValueSingle => GeneratedValueSingle::fromJustValue($option),
            [...$shorter, ...$cleared],
        ));
    }

    /**
     * @param array<mixed> $codes as a property gets them, with no type
     *
     * @return list<CallFault>
     */
    public static function faults(array $codes): array
    {
        $faults = [];
        foreach ($codes as $code) {
            Assert::integer($code);
            $faults[] = CallFault::from($code);
        }

        return $faults;
    }
}
