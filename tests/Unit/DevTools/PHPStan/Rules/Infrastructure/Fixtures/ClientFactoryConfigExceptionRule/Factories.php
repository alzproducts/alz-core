<?php

declare(strict_types=1);

namespace App\Infrastructure\ClientFactoryFixture;

use App\Domain\Exceptions\InvalidConfigurationException;
use RuntimeException;
use Webmozart\Assert\Assert;

final class FixtureClientFactory
{
    public static function generic(?string $key): string
    {
        return $key ?? throw new RuntimeException('FIXTURE_KEY is missing'); // error
    }

    public static function asserted(?string $key): string
    {
        Assert::notNull($key); // error

        return $key;
    }

    public static function domain(?string $key): string
    {
        return $key ?? throw new InvalidConfigurationException('FIXTURE_KEY');
    }
}

final class FixtureMapper
{
    public static function generic(?string $key): string
    {
        return $key ?? throw new RuntimeException('Missing key');
    }
}
