<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

use Webmozart\Assert\Assert;

final class JsonFile
{
    /**
     * @return array<string, mixed>
     */
    public static function read(string $path): array
    {
        Assert::fileExists($path);
        $decoded = \json_decode((string) \file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        Assert::isMap($decoded, "{$path} does not hold a JSON object");

        return $decoded;
    }

    /**
     * @param array<string, mixed> $value
     */
    public static function write(string $path, array $value): void
    {
        $json = \json_encode($value, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

        // intentional: written beside the target and renamed, so a run killed mid-write leaves no half file that reads as a result.
        \file_put_contents("{$path}.partial", $json . "\n");
        \rename("{$path}.partial", $path);
    }
}
