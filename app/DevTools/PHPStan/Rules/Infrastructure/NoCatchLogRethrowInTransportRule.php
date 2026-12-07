<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Infrastructure;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\Expression;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<Catch_>
 */
final class NoCatchLogRethrowInTransportRule implements Rule
{
    private const array LOG_METHODS = ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency', 'log'];

    public function getNodeType(): string
    {
        return Catch_::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! self::isTransport($scope) || ! $node->var instanceof Variable || ! \is_string($node->var->name)) {
            return [];
        }

        $statements = $node->stmts;
        $last = \array_pop($statements);

        if ($statements === [] || ! self::rethrows($last, $node->var->name) || \array_filter($statements, static fn(Node $statement): bool => ! self::isLogCall($statement)) !== []) {
            return [];
        }

        return [
            RuleErrorBuilder::message('Transport catch block only logs and rethrows the caught exception.')
                ->identifier('alz.noCatchLogRethrowInTransport')
                ->tip('Translate it to the Domain API exception for the condition (see LinnworksHttpTransport), or let it propagate.')
                ->build(),
        ];
    }

    private static function isTransport(Scope $scope): bool
    {
        $class = $scope->getClassReflection();

        if ($class === null || ! \str_starts_with($class->getName(), 'App\\Infrastructure\\')) {
            return false;
        }

        $shortName = $class->getNativeReflection()->getShortName();

        return \str_ends_with($shortName, 'Transport') && ! \str_starts_with($shortName, 'Logging');
    }

    private static function rethrows(?Node $statement, string $caught): bool
    {
        return $statement instanceof Expression
            && $statement->expr instanceof Throw_
            && $statement->expr->expr instanceof Variable
            && $statement->expr->expr->name === $caught;
    }

    private static function isLogCall(Node $statement): bool
    {
        if (! $statement instanceof Expression) {
            return false;
        }

        $call = $statement->expr;

        return ($call instanceof MethodCall || $call instanceof StaticCall)
            && $call->name instanceof Identifier
            && \in_array($call->name->toLowerString(), self::LOG_METHODS, true);
    }
}
