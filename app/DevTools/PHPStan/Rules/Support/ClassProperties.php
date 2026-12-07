<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Support;

use PhpParser\Modifiers;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Class_;

/**
 * Instance properties a class declares, promoted constructor parameters included, read from its AST.
 */
final class ClassProperties
{
    /**
     * @return array<string, array{readonly: bool, line: int}>
     */
    public static function declared(Class_ $class): array
    {
        $properties = [];

        foreach ($class->getProperties() as $property) {
            foreach ($property->isStatic() ? [] : $property->props as $prop) {
                $properties[$prop->name->toString()] = ['readonly' => $property->isReadonly(), 'line' => $property->getStartLine()];
            }
        }

        foreach (self::promoted($class) as $param) {
            $properties[self::name($param)] = ['readonly' => ($param->flags & Modifiers::READONLY) !== 0, 'line' => $param->getStartLine()];
        }

        return $properties;
    }

    /**
     * @return array<string, int> line of each property that is not readonly, keyed by name; none in a readonly class
     */
    public static function mutable(Class_ $class): array
    {
        if ($class->isReadonly()) {
            return [];
        }

        $mutable = \array_filter(self::declared($class), static fn(array $property): bool => ! $property['readonly']);

        return \array_map(static fn(array $property): int => $property['line'], $mutable);
    }

    /**
     * @return list<Param>
     */
    private static function promoted(Class_ $class): array
    {
        return \array_values(\array_filter($class->getMethod('__construct')->params ?? [], static fn(Param $param): bool => $param->isPromoted()));
    }

    private static function name(Param $param): string
    {
        return $param->var instanceof Variable && \is_string($param->var->name) ? $param->var->name : '';
    }
}
