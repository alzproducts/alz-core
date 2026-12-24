<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Presentation;

use PhpParser\Node;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\NullableType;
use PhpParser\Node\Param;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use Spatie\LaravelData\Attributes\Validation\BooleanType;
use Spatie\LaravelData\Attributes\Validation\Nullable;

/**
 * Boolean filters of a `List*RequestDTO` are real booleans validated as such: clients send `1` or `0`.
 *
 * @implements Rule<Param>
 */
final class ListRequestBooleanFilterRule implements Rule
{
    private const string BOOLEAN_NAME = '/^(is|has|in|include)_/';

    public function getNodeType(): string
    {
        return Param::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node->isPromoted() || ! self::isListRequest($scope) || ! $node->var instanceof Variable || ! \is_string($node->var->name)) {
            return [];
        }

        $type = self::typeName($node);
        $isMistypedFilter = $type === 'string' && \preg_match(self::BOOLEAN_NAME, $node->var->name) === 1;
        $isUnvalidatedFilter = $type === 'bool' && \array_diff([Nullable::class, BooleanType::class], self::attributes($node, $scope)) !== [];

        if (! $isMistypedFilter && ! $isUnvalidatedFilter) {
            return [];
        }

        return [
            RuleErrorBuilder::message("Declare the boolean filter \${$node->var->name} as #[Nullable, BooleanType] with a bool type.")
                ->identifier('alz.listRequestBooleanFilter')
                ->tip('Clients send 1 or 0; the boolean rule answers true and false with a 422 (see ListProductsRequestDTO).')
                ->build(),
        ];
    }

    private static function isListRequest(Scope $scope): bool
    {
        $class = $scope->getClassReflection();

        return $class !== null
            && \str_starts_with($class->getName(), 'App\\Presentation\\Http\\')
            && \preg_match('/^List\w*RequestDTO$/', $class->getNativeReflection()->getShortName()) === 1;
    }

    private static function typeName(Param $param): ?string
    {
        $type = $param->type instanceof NullableType ? $param->type->type : $param->type;

        return $type instanceof Identifier ? $type->toLowerString() : null;
    }

    /**
     * @return list<string>
     */
    private static function attributes(Param $param, Scope $scope): array
    {
        $names = [];

        foreach ($param->attrGroups as $group) {
            foreach ($group->attrs as $attribute) {
                $names[] = $scope->resolveName($attribute->name);
            }
        }

        return $names;
    }
}
