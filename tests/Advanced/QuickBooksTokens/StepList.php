<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksTokens;

use Eris\Generator;
use Eris\Generator\GeneratedValue;
use Eris\Generator\GeneratedValueOptions;
use Eris\Generator\GeneratedValueSingle;
use Eris\Random\RandomRange;
use LogicException;

/**
 * What happens to the connection, in order, each step after a wait of whole minutes. A step can meet one fault, and another call
 * can finish while it waits for the lock. Shrinks by dropping one step, wait, fault or other call at a time.
 *
 * @phpstan-type Call array{action: value-of<TokenAction>, fault: value-of<StepFault>|null}
 * @phpstan-type Step array{wait: int, call: Call, meanwhile: Call|null}
 *
 * @implements Generator<list<Step>>
 */
final readonly class StepList implements Generator
{
    /** Past the hour an access token lives, so a wait can end before, on and after its expiry. */
    private const int LONGEST_WAIT = 70;

    private const int MOST_STEPS = 12;

    private const int CALLS_FOR_EACH_FAULT = 4;

    private const int STEPS_FOR_EACH_MEANWHILE = 3;

    /** @var list<TokenAction> asking comes most often, as it does in production */
    private const array ACTIONS = [
        TokenAction::AskForToken,
        TokenAction::AskForToken,
        TokenAction::AskForToken,
        TokenAction::WeeklyRefresh,
        TokenAction::WeeklyRefresh,
        TokenAction::Connect,
        TokenAction::Connect,
        TokenAction::Disconnect,
        TokenAction::ForcedDisconnect,
    ];

    /**
     * @return GeneratedValueSingle<list<Step>>
     */
    public function __invoke(mixed $size, RandomRange $rand): GeneratedValueSingle
    {
        $steps = [];
        for ($left = $rand->rand(1, self::MOST_STEPS); $left > 0; --$left) {
            $steps[] = [
                'wait' => $rand->rand(0, 1) === 0 ? 0 : $rand->rand(1, self::LONGEST_WAIT),
                'call' => self::call($rand),
                'meanwhile' => $rand->rand(1, self::STEPS_FOR_EACH_MEANWHILE) === 1 ? self::call($rand) : null,
            ];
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
            foreach (self::simplerSteps($step) as $simplerStep) {
                $simpler[] = \array_values(\array_replace($steps, [$place => $simplerStep]));
            }
        }

        // intentional: Eris throws on no options, and skips an option equal to the value it is shrinking.
        $options = [...$shorter, ...$simpler];
        $options = $options === [] ? [$steps] : $options;

        return new GeneratedValueOptions(\array_map(
            static fn(array $option): GeneratedValueSingle => GeneratedValueSingle::fromJustValue($option),
            $options,
        ));
    }

    /**
     * @param Step $step
     *
     * @return list<Step>
     */
    private static function simplerSteps(array $step): array
    {
        $simpler = [];
        if ($step['wait'] > 0) {
            $simpler[] = ['wait' => 0] + $step;
        }
        if ($step['call']['fault'] !== null) {
            $simpler[] = ['call' => ['fault' => null] + $step['call']] + $step;
        }
        if ($step['meanwhile'] !== null) {
            $simpler[] = ['meanwhile' => null] + $step;
            if ($step['meanwhile']['fault'] !== null) {
                $simpler[] = ['meanwhile' => ['fault' => null] + $step['meanwhile']] + $step;
            }
        }

        return $simpler;
    }

    /**
     * @return Call
     */
    private static function call(RandomRange $rand): array
    {
        $faults = StepFault::cases();
        $fault = $rand->rand(1, self::CALLS_FOR_EACH_FAULT) === 1
            ? $faults[$rand->rand(0, \count($faults) - 1)] ?? throw new LogicException('Picked past the last fault')
            : null;
        $action = self::ACTIONS[$rand->rand(0, \count(self::ACTIONS) - 1)] ?? throw new LogicException('Picked past the last action');

        return ['action' => $action->value, 'fault' => $fault?->value];
    }
}
