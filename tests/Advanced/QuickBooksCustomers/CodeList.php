<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksCustomers;

use Eris\Generator;
use Eris\Generator\GeneratedValue;
use Eris\Generator\GeneratedValueOptions;
use Eris\Generator\GeneratedValueSingle;
use Eris\Random\RandomRange;
use Tests\Advanced\Runner\WholeNumber;
use Webmozart\Assert\Assert;

/**
 * A list of so many numbers from 0. Eris's own vector() shrinks by every combination of shrunk elements; this one
 * simplifies one number at a time.
 *
 * @implements Generator<list<int>>
 */
final readonly class CodeList implements Generator
{
    private WholeNumber $code;

    public function __construct(
        private int $length,
        int $highest,
    ) {
        $this->code = WholeNumber::between(0, $highest);
    }

    /**
     * @return GeneratedValueSingle<list<int>>
     */
    public function __invoke(mixed $size, RandomRange $rand): GeneratedValueSingle
    {
        $codes = [];
        for ($left = $this->length; $left > 0; --$left) {
            $codes[] = ($this->code)($size, $rand)->unbox();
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

        $simpler = [$element];
        foreach ($codes as $index => $code) {
            foreach ($this->code->shrink(GeneratedValueSingle::fromJustValue($code)) as $option) {
                $simpler[] = GeneratedValueSingle::fromJustValue(\array_values(\array_replace($codes, [$index => $option->unbox()])));
            }
        }

        return new GeneratedValueOptions($simpler);
    }
}
