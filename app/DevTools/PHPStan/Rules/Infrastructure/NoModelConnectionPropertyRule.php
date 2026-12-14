<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Infrastructure;

use Illuminate\Database\Eloquent\Model;
use PhpParser\Node;
use PhpParser\Node\Stmt\Property;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Ban declaring `$connection` on an Eloquent model: `pgsql` is alz-core's only connection and the default.
 *
 * @implements Rule<Property>
 */
final class NoModelConnectionPropertyRule implements Rule
{
    public function getNodeType(): string
    {
        return Property::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $classReflection = $scope->getClassReflection();

        if ($classReflection === null || ! $classReflection->is(Model::class) || ! self::declaresConnection($node)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(
                'Do not set $connection on an Eloquent model: models use the default pgsql, '
                . 'alz-core\'s only connection.',
            )
                ->identifier('alz.noModelConnectionProperty')
                ->build(),
        ];
    }

    private static function declaresConnection(Property $node): bool
    {
        foreach ($node->props as $prop) {
            if ($prop->name->toString() === 'connection') {
                return true;
            }
        }

        return false;
    }
}
