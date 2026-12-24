<?php

declare(strict_types=1);

namespace Tests\Advanced\VariantSkus;

use Eris\Generator;
use Eris\Generator\GeneratedValue;
use Eris\Generator\GeneratedValueOptions;
use Eris\Generator\GeneratedValueSingle;
use Eris\Random\RandomRange;
use LogicException;

/**
 * The attempts at a SKU in the order they are made, each with the calls that go wrong in it. Shrinks by dropping one attempt
 * or one fault at a time.
 *
 * @phpstan-type Attempt array<value-of<VendorCall>, value-of<CallFault>>
 *
 * @implements Generator<list<Attempt>>
 */
final readonly class AttemptList implements Generator
{
    private const int MOST_ATTEMPTS = 8;

    /** One call in this many goes wrong: often enough for a read-back or a delete to fail after the failure that led to it. */
    private const int CALLS_FOR_EACH_FAULT = 4;

    /**
     * @return GeneratedValueSingle<list<Attempt>>
     */
    public function __invoke(mixed $size, RandomRange $rand): GeneratedValueSingle
    {
        $attempts = [];
        for ($left = $rand->rand(1, self::MOST_ATTEMPTS); $left > 0; --$left) {
            $attempts[] = self::attempt($rand);
        }

        return GeneratedValueSingle::fromJustValue($attempts);
    }

    /**
     * @param GeneratedValue<mixed> $element
     *
     * @return GeneratedValueOptions<list<Attempt>>
     */
    public function shrink(GeneratedValue $element): GeneratedValueOptions
    {
        /** @var list<Attempt> $attempts */
        $attempts = $element->unbox();

        $shorter = [];
        $simpler = [];
        foreach ($attempts as $place => $faults) {
            $shorter[] = \array_values(\array_diff_key($attempts, [$place => true]));
            foreach (\array_keys($faults) as $call) {
                $simpler[] = \array_values(\array_replace($attempts, [$place => \array_diff_key($faults, [$call => true])]));
            }
        }

        return new GeneratedValueOptions(\array_map(
            static fn(array $option): GeneratedValueSingle => GeneratedValueSingle::fromJustValue($option),
            [...$shorter, ...$simpler],
        ));
    }

    /**
     * @return Attempt
     */
    private static function attempt(RandomRange $rand): array
    {
        $faults = [];
        foreach (VendorCall::cases() as $call) {
            if ($rand->rand(1, self::CALLS_FOR_EACH_FAULT) === 1) {
                $possible = $call->possibleFaults();
                $fault = $possible[$rand->rand(0, \count($possible) - 1)] ?? throw new LogicException('Picked past the last fault');
                $faults[$call->value] = $fault->value;
            }
        }

        return $faults;
    }
}
