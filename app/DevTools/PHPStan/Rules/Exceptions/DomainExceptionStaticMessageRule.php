<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Exceptions;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use Throwable;

/**
 * Sentry groups events by exception message, so a message carrying an ID or name splits one fault into many groups.
 *
 * @implements Rule<CallLike>
 */
final readonly class DomainExceptionStaticMessageRule implements Rule
{
    public function __construct(
        private ReflectionProvider $reflectionProvider,
    ) {}

    public function getNodeType(): string
    {
        return CallLike::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $message = $this->messageArgument($node, $scope);

        if ($message === null || self::isStatic($message, $scope)) {
            return [];
        }

        return [
            RuleErrorBuilder::message('Domain exception message must be a static string: Sentry groups events by message.')
                ->identifier('alz.domainExceptionStaticMessage')
                ->tip('Keep the message fixed and carry the dynamic value in a readonly property returned from context().')
                ->build(),
        ];
    }

    private function messageArgument(CallLike $node, Scope $scope): ?Arg
    {
        if (! \str_starts_with($scope->getNamespace() ?? '', 'App\\Domain') || $node->isFirstClassCallable()) {
            return null;
        }

        $owner = $node instanceof StaticCall ? self::parentOfConcreteException($node, $scope) : $this->nativeException($node, $scope);
        $position = $owner === null ? null : self::messagePosition($owner);

        return $position === null ? null : self::argumentAt($node, $position);
    }

    private static function isStatic(Arg $message, Scope $scope): bool
    {
        $type = $scope->getType($message->value);

        return $type->isString()->yes() && $type->isConstantScalarValue()->yes();
    }

    /**
     * A native exception's constructor stores the message as is; a Domain exception's constructor decides its own.
     */
    private function nativeException(CallLike $node, Scope $scope): ?ClassReflection
    {
        if (! $node instanceof New_ || ! $node->class instanceof Name || ! $this->reflectionProvider->hasClass($scope->resolveName($node->class))) {
            return null;
        }

        $class = $this->reflectionProvider->getClass($scope->resolveName($node->class));

        return $class->implementsInterface(Throwable::class) && $class->hasConstructor() && $class->getConstructor()->getDeclaringClass()->isBuiltin()
            ? $class
            : null;
    }

    private static function parentOfConcreteException(StaticCall $node, Scope $scope): ?ClassReflection
    {
        $class = $scope->getClassReflection();

        $isParentConstructor = $node->class instanceof Name && $node->class->toLowerString() === 'parent'
            && $node->name instanceof Identifier && $node->name->toLowerString() === '__construct';

        if (! $isParentConstructor || $class === null || $class->isAbstract() || ! $class->implementsInterface(Throwable::class)) {
            return null;
        }

        return $class->getParentClass();
    }

    private static function messagePosition(ClassReflection $owner): ?int
    {
        if (! $owner->hasConstructor()) {
            return null;
        }

        foreach ($owner->getConstructor()->getVariants() as $variant) {
            foreach ($variant->getParameters() as $position => $parameter) {
                if ($parameter->getName() === 'message') {
                    return $position;
                }
            }
        }

        return null;
    }

    private static function argumentAt(CallLike $node, int $position): ?Arg
    {
        foreach ($node->getArgs() as $index => $arg) {
            if ($arg->name !== null ? $arg->name->toString() === 'message' : $index === $position) {
                return $arg->unpack ? null : $arg;
            }
        }

        return null;
    }
}
