<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture\Fixtures\NoEchoRule;

final class Printer
{
    public function emit(string $text): string
    {
        echo $text;
        print $text;

        return $text;
    }
}
