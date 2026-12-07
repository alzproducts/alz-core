<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Presentation;

use App\DevTools\PHPStan\Rules\Support\ClassProperties;
use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<InClassNode>
 */
final class MiddlewareReadonlyClassRule implements Rule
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
        $original = $node->getOriginalNode();

        if (! $original instanceof Class_ || ! self::couldBeReadonly($class, $original)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf('Middleware %s holds only readonly properties; declare it final readonly class.', $class->getDisplayName()))
                ->identifier('alz.middlewareReadonlyClass')
                ->tip('Canonical: DetectRefreshMiddleware.')
                ->build(),
        ];
    }

    private static function couldBeReadonly(ClassReflection $class, Class_ $original): bool
    {
        $parent = $class->getParentClass();

        return MiddlewareClass::matches($class)
            && ! $original->isReadonly()
            && ! $original->isAbstract()
            && ($parent === null || $parent->isReadOnly())
            && ClassProperties::mutable($original) === [];
    }
}
