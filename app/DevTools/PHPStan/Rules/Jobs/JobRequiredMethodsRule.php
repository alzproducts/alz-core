<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Jobs;

use PhpParser\Node;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Stmt\ClassLike;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<InClassNode>
 */
final class JobRequiredMethodsRule implements Rule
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
        $classReflection = $node->getClassReflection();

        if (! self::isConcreteJobClass($classReflection)) {
            return [];
        }

        $runsOnce = self::declaresOneTry($node->getOriginalNode()) && ! $classReflection->hasNativeMethod('retryUntil');

        return self::findMissingMethodErrors($classReflection, $runsOnce);
    }

    private static function isConcreteJobClass(ClassReflection $classReflection): bool
    {
        return \str_contains($classReflection->getName(), 'App\\Infrastructure\\Jobs\\')
            && ! $classReflection->isAbstract()
            && ! $classReflection->isEnum();
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private static function findMissingMethodErrors(ClassReflection $classReflection, bool $runsOnce): array
    {
        $errors = [];

        if (! $runsOnce && ! $classReflection->hasNativeProperty('backoff') && ! $classReflection->hasNativeMethod('backoff')) {
            $errors[] = self::buildMethodError('Job must define a $backoff property or backoff() method for retry delay strategy.');
        }

        if (! self::hasMiddleware($classReflection) && ! $classReflection->hasNativeMethod('failed')) {
            $errors[] = self::buildMethodError('Job must define a failed() method for cleanup after retries are exhausted.');
        }

        return $errors;
    }

    private static function declaresOneTry(ClassLike $class): bool
    {
        foreach ($class->getProperties() as $property) {
            foreach ($property->props as $declared) {
                if ($declared->name->toString() === 'tries') {
                    return $declared->default instanceof Int_ && $declared->default->value === 1;
                }
            }
        }

        return false;
    }

    private static function hasMiddleware(ClassReflection $classReflection): bool
    {
        if ($classReflection->hasNativeMethod('middleware')) {
            return true;
        }

        $parentClass = $classReflection->getParentClass();

        return $parentClass !== null && $parentClass->hasNativeMethod('middleware');
    }

    private static function buildMethodError(string $message): IdentifierRuleError
    {
        return RuleErrorBuilder::message($message)
            ->identifier('alz.jobRequiredMethod')
            ->build();
    }
}
