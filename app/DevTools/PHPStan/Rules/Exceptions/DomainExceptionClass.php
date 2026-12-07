<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Exceptions;

use PHPStan\Reflection\ClassReflection;
use Throwable;

final class DomainExceptionClass
{
    public static function matches(ClassReflection $class): bool
    {
        $name = $class->getName();

        return \str_starts_with($name, 'App\\Domain\\')
            && \str_contains($name, '\\Exceptions\\')
            && $class->isClass()
            && $class->implementsInterface(Throwable::class);
    }
}
