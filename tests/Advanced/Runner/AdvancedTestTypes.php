<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

use Webmozart\Assert\Assert;

final class AdvancedTestTypes
{
    public const string FILE = 'tests/Advanced/types.json';

    /**
     * @return list<string>
     */
    public static function allowed(string $root): array
    {
        $allowed = JsonFile::read($root . '/' . self::FILE)['allowed'] ?? null;
        Assert::isMap($allowed, self::FILE . ' has no allowed types');

        return \array_keys($allowed);
    }
}
