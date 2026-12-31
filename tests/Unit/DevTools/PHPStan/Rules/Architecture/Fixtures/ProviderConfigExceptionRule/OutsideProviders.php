<?php

declare(strict_types=1);

namespace App\Presentation\RuleFixture;

use RuntimeException;

final class OrdersCommand
{
    public static function salt(): string
    {
        $salt = \config('orders.salt');

        return \is_string($salt) ? $salt : throw new RuntimeException('No salt');
    }
}
