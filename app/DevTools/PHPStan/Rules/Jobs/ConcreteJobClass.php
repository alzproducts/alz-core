<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Jobs;

use PHPStan\Reflection\ClassReflection;

final class ConcreteJobClass
{
    private const string JOBS_NAMESPACE = 'App\\Infrastructure\\Jobs\\';

    private const string JOB_MIDDLEWARE_NAMESPACE = 'App\\Infrastructure\\Jobs\\Middleware\\';

    public static function matches(ClassReflection $classReflection): bool
    {
        return self::isJobClassName($classReflection->getName())
            && ! $classReflection->isAbstract()
            && ! $classReflection->isEnum();
    }

    public static function isJobClassName(string $className): bool
    {
        return \str_contains($className, self::JOBS_NAMESPACE)
            && ! \str_contains($className, self::JOB_MIDDLEWARE_NAMESPACE);
    }
}
