<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Jobs;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<InClassNode>
 */
final class JobNamingPrefixRule implements Rule
{
    private const array ALLOWED_PREFIXES = [
        'Sync',
        'Process',
        'Reconcile',
        'Set',
        'Update',
        'Cleanup',
        'Record',
    ];

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $classReflection = $node->getClassReflection();

        if (! self::isConcreteJobClass($classReflection)) {
            return [];
        }

        $shortName = $classReflection->getNativeReflection()->getShortName();

        return self::hasValidPrefix($shortName) ? [] : [self::buildError($shortName)];
    }

    private static function isConcreteJobClass(ClassReflection $classReflection): bool
    {
        return \str_contains($classReflection->getName(), 'App\\Infrastructure\\Jobs\\')
            && ! $classReflection->isAbstract()
            && ! $classReflection->isEnum();
    }

    private static function hasValidPrefix(string $shortName): bool
    {
        return \array_any(
            self::ALLOWED_PREFIXES,
            static fn(string $prefix): bool => \str_starts_with($shortName, $prefix),
        );
    }

    private static function buildError(string $shortName): IdentifierRuleError
    {
        return RuleErrorBuilder::message(
            \sprintf(
                'Job class name "%s" must start with one of: %s.',
                $shortName,
                \implode(', ', self::ALLOWED_PREFIXES),
            ),
        )
            ->identifier('alz.jobNamingPrefix')
            ->build();
    }
}
