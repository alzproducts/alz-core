<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Application;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Expression;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * A silent early return is otherwise indistinguishable from the use case never running.
 *
 * @implements Rule<InClassMethodNode>
 */
final class UseCaseExecuteOpensWithInfoLogRule implements Rule
{
    public function getNodeType(): string
    {
        return InClassMethodNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $method = $node->getOriginalNode();
        $class = $node->getClassReflection();

        if (! self::isUseCaseExecute($node) || self::isInfoLog($method->stmts[0] ?? null)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf('%s::execute() must open with an info log as its first statement.', $class->getDisplayName()))
                ->identifier('alz.useCaseExecuteOpensWithInfoLog')
                ->tip('Make $this->logger->info(...) the first statement, before guard clauses and early returns.')
                ->build(),
        ];
    }

    private static function isUseCaseExecute(InClassMethodNode $node): bool
    {
        $class = $node->getClassReflection();
        $method = $node->getOriginalNode();

        return $method->name->toLowerString() === 'execute'
            && $method->stmts !== null
            && ! $class->isAbstract()
            && \str_starts_with($class->getName(), 'App\\Application\\')
            && \str_ends_with($class->getName(), 'UseCase');
    }

    private static function isInfoLog(?Node $statement): bool
    {
        if (! $statement instanceof Expression) {
            return false;
        }

        $call = $statement->expr;

        return ($call instanceof MethodCall || $call instanceof StaticCall)
            && $call->name instanceof Identifier
            && $call->name->toLowerString() === 'info';
    }
}
