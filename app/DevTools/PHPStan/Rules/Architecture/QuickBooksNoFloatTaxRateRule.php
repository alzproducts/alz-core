<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture;

use App\Domain\QuickBooks\OrderSync\Enums\SupportedVatRate;
use App\Domain\ValueObjects\TaxRate;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;

/**
 * QuickBooks code never reads a tax rate's float: SupportedVatRate turns the rate into exact decimal arithmetic.
 *
 * @implements Rule<Expr>
 */
final class QuickBooksNoFloatTaxRateRule implements Rule
{
    public function getNodeType(): string
    {
        return Expr::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node instanceof MethodCall && ! $node instanceof PropertyFetch) {
            return [];
        }

        if (! self::isQuickBooksCode($scope) || ! self::readsFloat($node) || ! self::isTaxRate($node->var, $scope)) {
            return [];
        }

        return [
            RuleErrorBuilder::message('QuickBooks code reads the float value of a TaxRate.')
                ->identifier('alz.quickBooksNoFloatTaxRate')
                ->tip('Convert it with SupportedVatRate::fromTaxRate() and use vatOn() or multiplier().')
                ->build(),
        ];
    }

    private static function isQuickBooksCode(Scope $scope): bool
    {
        return \preg_match('/^App\\\\\w+\\\\QuickBooks(\\\\|$)/', $scope->getNamespace() ?? '') === 1
            && $scope->getClassReflection()?->getName() !== SupportedVatRate::class;
    }

    private static function readsFloat(MethodCall|PropertyFetch $node): bool
    {
        return $node->name instanceof Identifier
            && $node->name->toString() === ($node instanceof MethodCall ? 'toDecimal' : 'percentage');
    }

    private static function isTaxRate(Expr $receiver, Scope $scope): bool
    {
        return (new ObjectType(TaxRate::class))->isSuperTypeOf(TypeCombinator::removeNull($scope->getType($receiver)))->yes();
    }
}
