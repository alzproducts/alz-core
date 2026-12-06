<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture\Fixtures\UseCaseSinglePublicMethodRule\Application\Demo\Results;

final class NotAUseCaseFile
{
    public function first(): int
    {
        return 1;
    }

    public function second(): int
    {
        return 2;
    }
}
