<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture\Fixtures\UseCaseSinglePublicMethodRule\Application\Demo\UseCases;

final class ValidDemoUseCase
{
    public function __construct() {}

    public function execute(): int
    {
        return $this->helper() + self::staticHelper();
    }

    private function helper(): int
    {
        return 1;
    }

    protected function inherited(): int
    {
        return 2;
    }

    private static function staticHelper(): int
    {
        return 3;
    }
}
