<?php

declare(strict_types=1);

namespace Tests\Advanced\CallTracking;

use Eris\Generator;
use Eris\Generator\GeneratedValue;
use Eris\Generator\GeneratedValueOptions;
use Eris\Generator\GeneratedValueSingle;
use Eris\Random\RandomRange;

/**
 * Requests for a number in the order they arrive, each after a wait of whole hours. Shrinks by dropping one request or one wait
 * at a time.
 *
 * @phpstan-type Request array{wait: int, visitor: int, consent: bool}
 *
 * @implements Generator<list<Request>>
 */
final readonly class RequestList implements Generator
{
    public const int MOST_VISITORS = 5;

    /** One hour past the longest window, so a wait can end before, on and after the window's edge. */
    public const int LONGEST_WAIT = CallNumberHistory::LONGEST_WINDOW + 1;

    private const int MOST_REQUESTS = 14;

    private const int REQUESTS_FOR_EACH_REFUSED_CONSENT = 6;

    /**
     * @return GeneratedValueSingle<list<Request>>
     */
    public function __invoke(mixed $size, RandomRange $rand): GeneratedValueSingle
    {
        $requests = [];
        for ($left = $rand->rand(1, self::MOST_REQUESTS); $left > 0; --$left) {
            $requests[] = [
                'wait' => $rand->rand(0, 1) === 0 ? 0 : $rand->rand(1, self::LONGEST_WAIT),
                'visitor' => $rand->rand(0, self::MOST_VISITORS - 1),
                'consent' => $rand->rand(1, self::REQUESTS_FOR_EACH_REFUSED_CONSENT) !== 1,
            ];
        }

        return GeneratedValueSingle::fromJustValue($requests);
    }

    /**
     * @param GeneratedValue<mixed> $element
     *
     * @return GeneratedValueOptions<list<Request>>
     */
    public function shrink(GeneratedValue $element): GeneratedValueOptions
    {
        /** @var list<Request> $requests */
        $requests = $element->unbox();

        $shorter = [];
        $sooner = [];
        foreach ($requests as $place => $request) {
            $shorter[] = \array_values(\array_diff_key($requests, [$place => true]));
            if ($request['wait'] > 0) {
                $sooner[] = \array_values(\array_replace($requests, [$place => ['wait' => 0] + $request]));
            }
        }

        // intentional: Eris throws on no options, and skips an option equal to the value it is shrinking.
        $options = [...$shorter, ...$sooner];
        $options = $options === [] ? [$requests] : $options;

        return new GeneratedValueOptions(\array_map(
            static fn(array $option): GeneratedValueSingle => GeneratedValueSingle::fromJustValue($option),
            $options,
        ));
    }
}
