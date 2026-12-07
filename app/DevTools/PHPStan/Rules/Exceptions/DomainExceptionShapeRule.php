<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Exceptions;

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
final class DomainExceptionShapeRule implements Rule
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

        if (! DomainExceptionClass::matches($class) || ! $original instanceof Class_) {
            return [];
        }

        $errors = self::finalityErrors($class, $original);

        foreach (ClassProperties::mutable($original) as $name => $line) {
            $errors[] = self::error(\sprintf('Domain exception property $%s must be readonly.', $name), $line);
        }

        return $errors;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private static function finalityErrors(ClassReflection $class, Class_ $original): array
    {
        if ($class->isAbstract() || $class->isFinal()) {
            return [];
        }

        return [self::error(\sprintf('Concrete Domain exception %s must be final.', $class->getDisplayName()), $original->getStartLine())];
    }

    private static function error(string $message, int $line): IdentifierRuleError
    {
        return RuleErrorBuilder::message($message)
            ->identifier('alz.domainExceptionShape')
            ->line($line)
            ->build();
    }
}
