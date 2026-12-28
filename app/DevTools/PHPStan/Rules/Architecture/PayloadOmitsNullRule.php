<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture;

use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Return_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\MixedType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * HelpScout resources and Linnworks requests omit null fields: the alz-admin Zod schemas and the Linnworks write endpoints reject them.
 *
 * @implements Rule<Return_>
 */
final class PayloadOmitsNullRule implements Rule
{
    private const array NAMESPACES = [
        'App\\Presentation\\Http\\HelpScout\\Resources',
        'App\\Infrastructure\\Linnworks\\Requests',
    ];

    public function getNodeType(): string
    {
        return Return_::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if ($node->expr === null || $scope->isInAnonymousFunction() || $scope->getFunctionName() !== 'toArray' || ! self::isPayload($scope)) {
            return [];
        }

        if (self::isArrayFilter($node->expr, $scope) || ! self::holdsNull($scope->getType($node->expr))) {
            return [];
        }

        return [
            RuleErrorBuilder::message('toArray() returns a field that may be null; omit it instead.')
                ->identifier('alz.payloadOmitsNull')
                ->tip('Wrap the array: \array_filter([...], static fn(mixed $value): bool => $value !== null).')
                ->build(),
        ];
    }

    private static function isPayload(Scope $scope): bool
    {
        $namespace = $scope->getNamespace() ?? '';

        return \array_any(self::NAMESPACES, static fn(string $payload): bool => \str_starts_with($namespace, $payload));
    }

    private static function isArrayFilter(Node $expression, Scope $scope): bool
    {
        return $expression instanceof FuncCall
            && $expression->name instanceof Name
            && \mb_strtolower($scope->resolveName($expression->name)) === 'array_filter';
    }

    private static function holdsNull(Type $payload): bool
    {
        $constantArrays = $payload->getConstantArrays();
        $values = $constantArrays === []
            ? [$payload->getIterableValueType()]
            : \array_merge(...\array_map(static fn(Type $array): array => $array->getValueTypes(), $constantArrays));

        return \array_any($values, static fn(Type $value): bool => ! $value instanceof MixedType && TypeCombinator::containsNull($value));
    }
}
