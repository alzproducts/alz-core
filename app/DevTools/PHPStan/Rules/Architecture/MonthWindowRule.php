<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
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
        if (! $node->name instanceof Identifier || ! \in_array($node->name->toLowerString(), self::MONTH_SUBTRACTIONS, true)) {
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
}
