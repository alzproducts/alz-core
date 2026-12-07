<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Presentation;

use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;

final class MiddlewareClass
{
    public static function matches(?ClassReflection $class): bool
    {
        return $class !== null
            && \str_starts_with($class->getName(), 'App\\Presentation\\Http\\')
            && \str_ends_with($class->getName(), 'Middleware');
    }

    public static function inScope(Scope $scope): bool
    {
        return self::matches($scope->getClassReflection());
    }
}
