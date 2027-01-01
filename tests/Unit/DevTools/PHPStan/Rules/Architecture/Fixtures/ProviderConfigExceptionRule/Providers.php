<?php

declare(strict_types=1);

namespace App\Providers\RuleFixture;

use App\Domain\Exceptions\InvalidConfigurationException;
use Illuminate\Support\Facades\Config;
use LogicException;
use RuntimeException;

final class OrdersServiceProvider
{
    public static function helperRead(): string
    {
        $salt = \config('orders.salt');

        if (! \is_string($salt)) {
            throw new RuntimeException('No salt'); // error
        }

        return $salt;
    }

    public static function facadeRead(): int
    {
        return Config::integer('orders.limit') ?: throw new LogicException('No limit'); // error
    }

    public static function typedFailure(): string
    {
        $salt = \config('orders.salt');

        return \is_string($salt) ? $salt : throw new InvalidConfigurationException('orders.salt');
    }

    public static function readsNoConfig(?object $user): object
    {
        return $user ?? throw new LogicException('The route has no auth middleware');
    }
}
