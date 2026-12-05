<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Subtracting months from a mid-month date overflows at month ends (31 May - 3 months = 3 March), leaving gaps
 * in a month window. Anchor on the first of the month: startOfMonth()->subMonths($n).
 *
 * @implements Rule<MethodCall>
 */
final class MonthWindowRule implements Rule
{
    private const array MONTH_SUBTRACTIONS = [
        'submonth', 'submonths', 'submonthnooverflow', 'submonthsnooverflow', 'submonthwithoverflow', 'submonthswithoverflow',
    ];

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    /** @return list<IdentifierRuleError> */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node->name instanceof Identifier || ! (\in_array($node->name->toLowerString(), self::MONTH_SUBTRACTIONS, true) || self::isMonthModify($node))) {
            return [];
        }

        $receiver = $node->var;
        if ($receiver instanceof MethodCall && $receiver->name instanceof Identifier && $receiver->name->toLowerString() === 'startofmonth') {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf('%s() on a date not anchored to the start of its month.', $node->name->toString()))
                ->identifier('alz.monthWindow')
                ->tip('Chain it straight after startOfMonth(): ->startOfMonth()->subMonths($n).')
                ->build(),
        ];
    }

    /** modify('-1 month') overflows the same way; modify('first day of -1 month') anchors itself. */
    private static function isMonthModify(MethodCall $node): bool
    {
        $first = $node->getArgs()[0] ?? null;
        if (! $node->name instanceof Identifier || $node->name->toLowerString() !== 'modify' || ! $first?->value instanceof String_) {
            return false;
        }

        $modifier = \mb_strtolower($first->value->value);

        return \preg_match('/-\s*\d*\s*months?\b/', $modifier) === 1 && ! \str_contains($modifier, 'first day of');
    }
}
