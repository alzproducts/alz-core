<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Infrastructure;

use App\DevTools\PHPStan\Rules\Support\UntransactedWrites;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * A failure between two writes leaves the first one saved, so a repository method that makes several needs a transaction.
 *
 * @implements Rule<InClassNode>
 */
final class MultipleWritesNeedTransactionRule implements Rule
{
    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $class = $node->getClassReflection();

        if (! $class->isClass() || ! \str_starts_with($class->getName(), 'App\\Infrastructure\\') || ! \str_ends_with($class->getName(), 'Repository')) {
            return [];
        }

        $errors = [];

        foreach (new UntransactedWrites($node->getOriginalNode())->methodsWithSeveral() as $method) {
            $errors[] = RuleErrorBuilder::message(\sprintf('%s::%s() makes several database writes with no transaction around them.', $class->getDisplayName(), $method->name->toString()))
                ->identifier('alz.multipleWritesNeedTransaction')
                ->line($method->getStartLine())
                ->tip('Wrap the writes in $this->eloquentGateway->transact(), or make the method private and call it only inside a transaction.')
                ->build();
        }

        return $errors;
    }
}
