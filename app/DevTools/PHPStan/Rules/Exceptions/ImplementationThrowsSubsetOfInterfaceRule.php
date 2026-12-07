<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Exceptions;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\Exceptions\DefaultExceptionTypeResolver;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;

/**
 * PHPStan proves an implementation's @throws against its body but cannot see past an interface, so a checked exception
 * missing from the interface's @throws reaches callers undeclared. Keeping each implementation's @throws a subset of its
 * interface's closes that gap.
 *
 * @implements Rule<InClassMethodNode>
 */
final readonly class ImplementationThrowsSubsetOfInterfaceRule implements Rule
{
    public function __construct(
        private DefaultExceptionTypeResolver $exceptionTypeResolver,
    ) {}

    public function getNodeType(): string
    {
        return InClassMethodNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $class = $node->getClassReflection();

        if (! $class->isClass() || ! \str_starts_with($class->getName(), 'App\\')) {
            return [];
        }

        $method = $node->getMethodReflection();
        $checked = $this->checkedClassNames($method->getThrowType(), $scope);
        $errors = [];

        foreach ($checked === [] ? [] : self::declaringInterfaces($class, $method->getName()) as $interface) {
            foreach (self::undeclared($checked, $interface->getNativeMethod($method->getName())->getThrowType()) as $exception) {
                $errors[] = self::error($exception, $interface, $method->getName());
            }
        }

        return $errors;
    }

    /**
     * @param list<string> $checked
     *
     * @return list<string>
     */
    private static function undeclared(array $checked, ?Type $interfaceThrows): array
    {
        return \array_values(\array_filter(
            $checked,
            static fn(string $exception): bool => $interfaceThrows === null || ! $interfaceThrows->isSuperTypeOf(new ObjectType($exception))->yes(),
        ));
    }

    /**
     * @return list<string>
     */
    private function checkedClassNames(?Type $throwType, Scope $scope): array
    {
        if ($throwType === null) {
            return [];
        }

        return \array_values(\array_filter(
            $throwType->getObjectClassNames(),
            fn(string $className): bool => $this->exceptionTypeResolver->isCheckedException($className, $scope),
        ));
    }

    /**
     * @return list<ClassReflection>
     */
    private static function declaringInterfaces(ClassReflection $class, string $methodName): array
    {
        $declaring = [];

        foreach ($class->getInterfaces() as $interface) {
            if (\str_starts_with($interface->getName(), 'App\\') && $interface->hasNativeMethod($methodName)) {
                $owner = $interface->getNativeMethod($methodName)->getDeclaringClass();
                $declaring[$owner->getName()] = $owner;
            }
        }

        return \array_values($declaring);
    }

    private static function error(string $exception, ClassReflection $interface, string $methodName): IdentifierRuleError
    {
        return RuleErrorBuilder::message(\sprintf(
            'Implementation @throws %s is not declared on %s::%s().',
            $exception,
            $interface->getDisplayName(),
            $methodName,
        ))
            ->identifier('alz.implementationThrowsSubsetOfInterface')
            ->tip('Add it to the interface method\'s @throws so callers typed against the interface handle it.')
            ->build();
    }
}
