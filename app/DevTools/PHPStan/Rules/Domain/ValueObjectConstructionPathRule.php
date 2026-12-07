<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Domain;

use JsonSerializable;
use PhpParser\Node;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<InClassNode>
 */
final class ValueObjectConstructionPathRule implements Rule
{
    /** intentional: synced data holds legacy values that today's validation rejects; every other value object always validates. */
    private const array TRUSTED_FACTORIES = [
        'App\\Domain\\Catalog\\Product\\ValueObjects\\Sku::fromtrusted',
        'App\\Domain\\Catalog\\Product\\ValueObjects\\Gtin::fromtrusted',
    ];

    private const string TRUSTED_NAME = '/^(?:from)?(?:trusted|unchecked|unvalidated|unsafe)/i';

    private const array WIRE_FORMAT_METHODS = ['tojson', 'jsonserialize'];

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

        if (! self::isValueObject($class->getName())) {
            return [];
        }

        $errors = $class->implementsInterface(JsonSerializable::class)
            ? [self::wireFormatError($class->getDisplayName() . ' implements JsonSerializable', $node->getOriginalNode()->getStartLine())]
            : [];

        foreach ($node->getOriginalNode()->getMethods() as $method) {
            \array_push($errors, ...self::methodErrors($class, $method));
        }

        return $errors;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private static function methodErrors(ClassReflection $class, ClassMethod $method): array
    {
        $name = $method->name->toLowerString();
        $subject = \sprintf('%s::%s()', $class->getDisplayName(), $method->name->toString());
        $errors = [];

        if (\in_array($name, self::WIRE_FORMAT_METHODS, true)) {
            $errors[] = self::wireFormatError($subject, $method->getStartLine());
        }

        if ($method->isStatic() && \preg_match(self::TRUSTED_NAME, $name) === 1 && ! \in_array($class->getName() . '::' . $name, self::TRUSTED_FACTORIES, true)) {
            $errors[] = RuleErrorBuilder::message($subject . ' adds a trusted construction path that skips validation.')
                ->identifier('alz.valueObjectConstructionPath')
                ->tip('Validate in the constructor or a validating factory; only Sku::fromTrusted() and Gtin::fromTrusted() skip validation.')
                ->line($method->getStartLine())
                ->build();
        }

        return $errors;
    }

    private static function isValueObject(string $className): bool
    {
        return \str_starts_with($className, 'App\\Domain\\')
            && (\str_contains($className, '\\ValueObjects\\') || \str_contains($className, 'ValueObject'));
    }

    private static function wireFormatError(string $subject, int $line): IdentifierRuleError
    {
        return RuleErrorBuilder::message($subject . ' commits a Domain value object to a wire format.')
            ->identifier('alz.valueObjectWireFormat')
            ->tip('Presentation resources own wire format; map the value object there.')
            ->line($line)
            ->build();
    }
}
