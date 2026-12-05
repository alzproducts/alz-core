<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Exceptions;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<InClassNode>
 */
final class DomainExceptionMustExtendBaseRule implements Rule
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
        if (! self::isDomainExceptionRequiringCheck($node)) {
            return [];
        }

        if (self::extendsAllowedBase($node)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(
                'Domain exception must extend App\\Domain\\Exceptions\\AbstractDomainException '
                . '(for business rule violations) or LogicException (for programming errors).',
            )
                ->identifier('alz.domainExceptionMustExtendBase')
                ->build(),
        ];
    }

    private static function isDomainExceptionRequiringCheck(InClassNode $node): bool
    {
        $classReflection = $node->getClassReflection();
        $className = $classReflection->getName();

        if (! \str_starts_with($className, 'App\\Domain\\') || ! \str_contains($className, '\\Exceptions\\')) {
            return false;
        }

        if ($className === 'App\\Domain\\Exceptions\\AbstractDomainException') {
            return false;
        }

        return ! $classReflection->isInterface();
    }

    private static function extendsAllowedBase(InClassNode $node): bool
    {
        $nativeReflection = $node->getClassReflection()->getNativeReflection();

        return $nativeReflection->isSubclassOf('App\\Domain\\Exceptions\\AbstractDomainException')
            || $nativeReflection->isSubclassOf('LogicException');
    }
}
