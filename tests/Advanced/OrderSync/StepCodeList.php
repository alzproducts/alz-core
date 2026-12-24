<?php

declare(strict_types=1);

namespace Tests\Advanced\OrderSync;

use Eris\Generator;
use Eris\Generator\GeneratedValue;
use Eris\Generator\GeneratedValueOptions;
use Eris\Generator\GeneratedValueSingle;
use Eris\Random\RandomRange;
use Tests\Advanced\Runner\WholeNumber;
use Webmozart\Assert\Assert;

/**
 * A history as step codes. Eris's own seq() shrinks by every combination of shrunk elements, which runs out of memory; this
 * one drops or simplifies one step at a time.
 *
 * @implements Generator<list<int>>
 */
final readonly class StepCodeList implements Generator
{
    private const int MOST_STEPS = 10;

    public function __construct(private SyncStepCodes $codes) {}

    /**
     * @return GeneratedValueSingle<list<int>>
     */
    public function __invoke(mixed $size, RandomRange $rand): GeneratedValueSingle
    {
        $code = WholeNumber::between(0, $this->codes->highest());
        $codes = [];
        for ($left = $rand->rand(1, self::MOST_STEPS); $left > 0; --$left) {
            $codes[] = $code($size, $rand)->unbox();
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
        $simpler = [];
        foreach ($codes as $index => $code) {
            $shorter[] = \array_values(\array_diff_key($codes, [$index => true]));
            foreach ($this->codes->simpler($code) as $simplerCode) {
                $simpler[] = \array_values(\array_replace($codes, [$index => $simplerCode]));
            }
        }

        return new GeneratedValueOptions(\array_map(
            static fn(array $option): GeneratedValueSingle => GeneratedValueSingle::fromJustValue($option),
            [...$shorter, ...$simpler],
        ));
    }
}
