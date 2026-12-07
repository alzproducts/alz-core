<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Presentation;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * String comparison that stops at the first differing byte leaks a secret's prefix through response timing.
 *
 * @implements Rule<Expr>
 */
final class MiddlewareSecretComparisonRule implements Rule
{
    private const array TIMING_UNSAFE_FUNCTIONS = ['strcmp', 'strcasecmp', 'strncmp', 'strncasecmp'];

    private const string SECRET_NAME = '/secret|signature|hmac|token|password|bypass/i';

    public function getNodeType(): string
    {
        return Expr::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! MiddlewareClass::inScope($scope) || ! self::isUnsafeComparison($node, $scope)) {
            return [];
        }

        return [
            RuleErrorBuilder::message('Middleware compares a secret with a timing-unsafe comparison.')
                ->identifier('alz.middlewareSecretComparison')
                ->tip('Use hash_equals($known, $supplied) for every HMAC, signature and bypass-secret comparison.')
                ->build(),
        ];
    }

    private static function isUnsafeComparison(Node $node, Scope $scope): bool
    {
        if ($node instanceof FuncCall) {
            return $node->name instanceof Name && \in_array($node->name->toLowerString(), self::TIMING_UNSAFE_FUNCTIONS, true);
        }

        if (! ($node instanceof BinaryOp\Identical || $node instanceof BinaryOp\NotIdentical || $node instanceof BinaryOp\Equal || $node instanceof BinaryOp\NotEqual)) {
            return false;
        }

        if (self::isConstant($node->left, $scope) || self::isConstant($node->right, $scope)) {
            return false;
        }

        return self::namesSecret($node->left) || self::namesSecret($node->right);
    }

    private static function isConstant(Expr $expr, Scope $scope): bool
    {
        return $scope->getType($expr)->isConstantValue()->yes();
    }

    private static function namesSecret(Expr $expr): bool
    {
        $name = match (true) {
            $expr instanceof Variable => $expr->name,
            $expr instanceof PropertyFetch, $expr instanceof NullsafePropertyFetch, $expr instanceof StaticPropertyFetch,
            $expr instanceof MethodCall, $expr instanceof NullsafeMethodCall, $expr instanceof StaticCall => $expr->name,
            $expr instanceof FuncCall => $expr->name,
            default => null,
        };

        $text = match (true) {
            \is_string($name) => $name,
            $name instanceof Identifier, $name instanceof Name => $name->toString(),
            default => '',
        };

        return \preg_match(self::SECRET_NAME, $text) === 1;
    }
}
