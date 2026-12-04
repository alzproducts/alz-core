<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture\Fixtures\UseCaseSinglePublicMethodRule\Application\Demo\UseCases;

final class InvalidDemoUseCase
{
    public function __construct() {}

    public function first(): int
    {
        return 1;
    }

    public function second(): int
    {
        return 2;
    }

    public static function third(): int
    {
        return 3;
    }
}
