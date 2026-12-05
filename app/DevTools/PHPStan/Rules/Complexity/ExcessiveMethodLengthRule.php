<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Complexity;

use PhpParser\Node;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<ClassMethod>
 */
final class ExcessiveMethodLengthRule implements Rule
{
    private const int DEFAULT_THRESHOLD = 20;
    private const int INFRASTRUCTURE_CLUSTER_THRESHOLD = 30;
    private const int CONSTRUCTOR_THRESHOLD = 40;

    private const array INFRASTRUCTURE_CLUSTER_SUFFIXES = ['Client', 'Repository', 'Transport'];

    private const array EXCLUDED_METHODS = [
        'toDomain',
        'toViewDomain',
        'fromModel',
        'toModelAttributes',
        'toSdk',
        'fromDomain',
        'provides',
        'casts',
        'attributesFromDomain',
        'toArray',
    ];

    public function getNodeType(): string
    {
        return ClassMethod::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (
            ! self::isInAppNamespace($scope)
            || self::isExcludedMethod($node)
            || self::isDtoConstructor($node, $scope)
            || self::isPromotionOnlyConstructor($node)
        ) {
            return [];
        }

        $threshold = self::resolveThreshold($node, $scope);
        $length = self::measureLength($node);

        if ($length === null || $length <= $threshold) {
            return [];
        }

        return [self::buildError($node->name->name, $length, $threshold)];
    }

    private static function resolveThreshold(ClassMethod $node, Scope $scope): int
    {
        if ($node->name->name === '__construct') {
            return self::CONSTRUCTOR_THRESHOLD;
        }

        return self::isInfrastructureCluster($scope) ? self::INFRASTRUCTURE_CLUSTER_THRESHOLD : self::DEFAULT_THRESHOLD;
    }

    private static function isInfrastructureCluster(Scope $scope): bool
    {
        $namespace = $scope->getNamespace();

        if ($namespace === null || !\str_starts_with($namespace, 'App\\Infrastructure\\')) {
            return false;
        }

        if (\str_contains($namespace, '\\Repositories')) {
            return true;
        }

        $name = $scope->getClassReflection()?->getName() ?? '';

        return \array_any(
            self::INFRASTRUCTURE_CLUSTER_SUFFIXES,
            static fn(string $suffix): bool => \str_ends_with($name, $suffix),
        );
    }

    private static function isInAppNamespace(Scope $scope): bool
    {
        $namespace = $scope->getNamespace();

        return $namespace !== null && \str_starts_with($namespace, 'App\\');
    }

    private static function isExcludedMethod(ClassMethod $node): bool
    {
        return \in_array($node->name->name, self::EXCLUDED_METHODS, true);
    }

    private static function isDtoConstructor(ClassMethod $node, Scope $scope): bool
    {
        if ($node->name->name !== '__construct') {
            return false;
        }

        $namespace = $scope->getNamespace();

        return $namespace !== null && \str_contains($namespace, '\\DTOs');
    }

    private static function isPromotionOnlyConstructor(ClassMethod $node): bool
    {
        if ($node->name->name !== '__construct' || $node->stmts !== []) {
            return false;
        }

        return \array_all($node->params, static fn(Param $param): bool => $param->isPromoted());
    }

    private static function measureLength(ClassMethod $node): ?int
    {
        $startLine = $node->getStartLine();
        $endLine = $node->getEndLine();

        if ($startLine === -1 || $endLine === -1) {
            return null;
        }

        // Attributes count toward the node's start line but are metadata, not body.
        // Skip past the last attribute group so length reflects the method body only.
        foreach ($node->attrGroups as $attrGroup) {
            $attrEndLine = $attrGroup->getEndLine();
            if ($attrEndLine !== -1 && $attrEndLine + 1 > $startLine) {
                $startLine = $attrEndLine + 1;
            }
        }

        return $endLine - $startLine;
    }

    private static function buildError(string $methodName, int $length, int $threshold): IdentifierRuleError
    {
        return RuleErrorBuilder::message(
            \sprintf(
                'Method %s() is %d lines long — exceeds the %d-line limit. Break it into smaller, focused methods.',
                $methodName,
                $length,
                $threshold,
            ),
        )
            ->identifier('alz.excessiveMethodLength')
            ->tip('Extract logical sections into well-named private methods, each with a single responsibility. Do not split arbitrarily at a line count — each extracted method should represent a coherent operation.')
            ->build();
    }
}
