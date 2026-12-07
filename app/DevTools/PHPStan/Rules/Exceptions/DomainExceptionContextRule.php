<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Exceptions;

use App\DevTools\PHPStan\Rules\Support\ClassProperties;
use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<InClassNode>
 */
final class DomainExceptionContextRule implements Rule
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
        if (! self::hidesProperties($node)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf(
                'Domain exception %s declares properties but does not override context().',
                $node->getClassReflection()->getDisplayName(),
            ))
                ->identifier('alz.domainExceptionContext')
                ->tip('Return the properties from context(), merged with parent::context(), so they reach the logs and Sentry.')
                ->build(),
        ];
    }

    private static function hidesProperties(InClassNode $node): bool
    {
        $original = $node->getOriginalNode();

        return DomainExceptionClass::matches($node->getClassReflection())
            && $original instanceof Class_
            && ClassProperties::declared($original) !== []
            && $original->getMethod('context') === null;
    }
}
