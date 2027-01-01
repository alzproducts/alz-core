<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\Expression;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<Catch_>
 */
final class NoCatchLogRethrowRule implements Rule
{
    private const string TRANSPORT_FIX = 'Translate it to the Domain API exception for the condition (see LinnworksHttpTransport), or let it propagate.';

    private const string APPLICATION_FIX = 'Let it propagate: Infrastructure has logged the technical detail and Presentation decides the response.';

    // intentional: an Application catch may raise a critical alert, which asks a person to act (canonical: QuickBooksTokenService)
    private const array APPLICATION_LOG_METHODS = ['debug', 'info', 'notice', 'warning', 'error', 'log'];

    private const array TRANSPORT_LOG_METHODS = [...self::APPLICATION_LOG_METHODS, 'critical', 'alert', 'emergency'];

    public function getNodeType(): string
    {
        return Catch_::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        [$logMethods, $fix] = self::logMethodsAndFix($scope);

        if (! self::onlyLogsAndRethrows($node, $logMethods)) {
            return [];
        }

        return [
            RuleErrorBuilder::message('Catch block only logs and rethrows the caught exception.')
                ->identifier('alz.noCatchLogRethrow')
                ->tip($fix)
                ->build(),
        ];
    }

    /**
     * @return array{list<string>, string} no log methods for a class the rule does not cover
     */
    private static function logMethodsAndFix(Scope $scope): array
    {
        $class = $scope->getClassReflection();

        return match (true) {
            $class === null => [[], ''],
            \str_starts_with($class->getName(), 'App\\Application\\') => [self::APPLICATION_LOG_METHODS, self::APPLICATION_FIX],
            self::isTransport($class) => [self::TRANSPORT_LOG_METHODS, self::TRANSPORT_FIX],
            default => [[], ''],
        };
    }

    private static function isTransport(ClassReflection $class): bool
    {
        $shortName = $class->getNativeReflection()->getShortName();

        return \str_starts_with($class->getName(), 'App\\Infrastructure\\')
            && \str_ends_with($shortName, 'Transport')
            && ! \str_starts_with($shortName, 'Logging');
    }

    /**
     * @param list<string> $logMethods
     */
    private static function onlyLogsAndRethrows(Catch_ $catch, array $logMethods): bool
    {
        $statements = $catch->stmts;
        $last = \array_pop($statements);

        return $catch->var instanceof Variable
            && \is_string($catch->var->name)
            && $statements !== []
            && self::rethrows($last, $catch->var->name)
            && \array_all($statements, static fn(Node $statement): bool => self::isCallTo($logMethods, $statement));
    }

    private static function rethrows(?Node $statement, string $caught): bool
    {
        return $statement instanceof Expression
            && $statement->expr instanceof Throw_
            && $statement->expr->expr instanceof Variable
            && $statement->expr->expr->name === $caught;
    }

    /**
     * @param list<string> $methods
     */
    private static function isCallTo(array $methods, Node $statement): bool
    {
        if (! $statement instanceof Expression) {
            return false;
        }

        $call = $statement->expr;

        return ($call instanceof MethodCall || $call instanceof StaticCall)
            && $call->name instanceof Identifier
            && \in_array($call->name->toLowerString(), $methods, true);
    }
}
