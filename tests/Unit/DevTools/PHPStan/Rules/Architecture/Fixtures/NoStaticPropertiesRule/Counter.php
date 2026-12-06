<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture\Fixtures\NoStaticPropertiesRule;

final class Counter
{
    private static int $total = 0;

    private int $own = 0;

    public function next(): int
    {
        static $calls = 0;

        return ++$calls + $this->own + self::$total;
    }
}
