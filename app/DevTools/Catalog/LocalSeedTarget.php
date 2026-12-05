<?php

declare(strict_types=1);

namespace App\DevTools\Catalog;

use Illuminate\Support\ConfigurationUrlParser;
use InvalidArgumentException;

final class LocalSeedTarget
{
    /**
     * intentional: repeats the seeder's singleton slot bounds — app/ must not import Database\Seeders.
     */
    private const int SALE_CATEGORY_SLOT_MIN = 2_000_000_000;

    private const int SALE_CATEGORY_SLOT_MAX = 2_000_000_099;

    private const array LOOPBACK_HOSTS = ['127.0.0.1', 'localhost', '::1'];

    public static function refusal(): ?string
    {
        if (! \app()->environment('local', 'testing')) {
            return 'Refusing to seed: the environment is not local or testing.';
        }

        $databaseRefusal = self::databaseHostRefusal();

        if ($databaseRefusal !== null) {
            return $databaseRefusal;
        }

        $saleCategoryId = \config()->get('shopwired.sale_category_id');

        if (! \is_int($saleCategoryId) || $saleCategoryId < self::SALE_CATEGORY_SLOT_MIN || $saleCategoryId > self::SALE_CATEGORY_SLOT_MAX) {
            return 'Refusing to seed: the sale category ID is outside the seed\'s reserved slots 2000000000-2000000099.';
        }

        return null;
    }

    private static function databaseHostRefusal(): ?string
    {
        $connection = \config()->array('database.connections.' . \config()->string('database.default'));

        if (! self::isLoopback($connection['host'] ?? null)) {
            return 'Refusing to seed: the default database connection host is not a loopback address.';
        }

        if (! self::urlIsLoopback($connection['url'] ?? null)) {
            return 'Refusing to seed: the default database connection URL does not name a loopback host.';
        }

        return null;
    }

    /**
     * A blank URL passes. Any other URL must name a loopback host, and the host Laravel's connector
     * resolves from it must be loopback too, since a `?host=` query option overrides the authority.
     */
    private static function urlIsLoopback(mixed $url): bool
    {
        if ($url === null || $url === '') {
            return true;
        }

        if (! \is_string($url) || ! self::isLoopback(\parse_url($url, PHP_URL_HOST))) {
            return false;
        }

        try {
            return self::isLoopback(new ConfigurationUrlParser()->parseConfiguration(['url' => $url])['host'] ?? null);
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    private static function isLoopback(mixed $host): bool
    {
        return \is_string($host) && \in_array(\mb_trim($host, '[]'), self::LOOPBACK_HOSTS, true);
    }
}
