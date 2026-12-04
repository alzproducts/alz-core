<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture;

use App\Domain\Shared\Money\ValueObjects\DecimalMoney;
use PhpParser\Node;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;

/**
 * ADR-0022: two DecimalMoney values are equal by amount, which === (identity) gets wrong. Compare with compare().
 * Pint's strict_comparison already rewrites ==.
 *
 * @implements Rule<BinaryOp>
 */
final class NoDecimalMoneyIdentityComparisonRule implements Rule
{
    public function getNodeType(): string
    {
        return BinaryOp::class;
    }

    /** @return list<IdentifierRuleError> */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! ($node instanceof Identical || $node instanceof NotIdentical)) {
            return [];
        }

        $money = new ObjectType(DecimalMoney::class);
        if (! $money->isSuperTypeOf($scope->getType($node->left))->yes() && ! $money->isSuperTypeOf($scope->getType($node->right))->yes()) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf('DecimalMoney compared with %s.', $node->getOperatorSigil()))
                ->identifier('alz.decimalMoneyIdentity')
                ->tip('Use $a->compare($b) === 0 (ADR-0022).')
                ->build(),
        ];
    }
}
