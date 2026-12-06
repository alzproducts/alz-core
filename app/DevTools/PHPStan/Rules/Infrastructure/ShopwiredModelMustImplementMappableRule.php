<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Infrastructure;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<InClassNode>
 */
final readonly class ShopwiredModelMustImplementMappableRule implements Rule
{
    public function __construct(
        private ReflectionProvider $reflectionProvider,
    ) {}

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! self::isApplicableModel($node)) {
            return [];
        }

        if (self::implementsConvertibleInterface($node) || $this->hasDedicatedMapper($node)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(
                'Shopwired/Catalog model must implement DomainConvertibleInterface '
                . '(toDomain) or EloquentDomainMappableInterface (bidirectional), '
                . 'or have a sibling Mappers\\{Model}Mapper class, to expose Domain conversion.',
            )
                ->identifier('alz.shopwiredModelMustImplementMappable')
                ->build(),
        ];
    }

    private static function isApplicableModel(InClassNode $node): bool
    {
        $classReflection = $node->getClassReflection();
        $className = $classReflection->getName();

        if (! self::isInShopwiredOrCatalogModels($className) || self::isExemptBySuffix($className)) {
            return false;
        }

        if ($classReflection->isInterface() || $classReflection->isAbstract()) {
            return false;
        }

        return $classReflection->getNativeReflection()
            ->isSubclassOf('Illuminate\\Database\\Eloquent\\Model');
    }

    private static function isExemptBySuffix(string $className): bool
    {
        return \str_ends_with($className, 'ViewModel')
            || \str_ends_with($className, 'ExtraDataModel')
            || \str_ends_with($className, 'LogModel');
    }

    private static function isInShopwiredOrCatalogModels(string $className): bool
    {
        if (! \str_contains($className, '\\Models\\')) {
            return false;
        }

        return \str_starts_with($className, 'App\\Infrastructure\\Shopwired\\Models\\')
            || \str_contains($className, '\\Infrastructure\\Catalog\\');
    }

    private function hasDedicatedMapper(InClassNode $node): bool
    {
        $mapperClass = \str_replace('\\Models\\', '\\Mappers\\', $node->getClassReflection()->getName()) . 'Mapper';

        return $this->reflectionProvider->hasClass($mapperClass);
    }

    private static function implementsConvertibleInterface(InClassNode $node): bool
    {
        return $node->getClassReflection()
            ->getNativeReflection()
            ->implementsInterface('App\\Infrastructure\\Contracts\\DomainConvertibleInterface');
    }
}
