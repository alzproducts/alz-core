<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

/**
 * No test calls `assertEquals()`: it compares loosely (`==`), so `'45.50'` equals `45.5`. PHPStan's `alz.noAssertEquals`
 * covers app/ and database/ but does not analyse tests/.
 */
final class NoAssertEqualsCheck
{
    // intentional: built by concatenation so this file does not itself contain a call
    public const string CALL = 'assert' . 'Equals(';

    public const string FIX = 'use assertSame(); compare objects with Tests\Support\SameValue::assert() or through their scalar accessors';

    public const array SCOPE_DIRECTORIES = ['tests'];

    /**
     * @param list<string> $paths repo-relative paths to scan
     * @param callable(string): string $read
     *
     * @return list<string> `file:line` offenders, each with the fix
     */
    public static function violations(array $paths, callable $read): array
    {
        $scanned = \array_values(\array_filter($paths, self::inScope(...)));

        if ($scanned === []) {
            return ['the file listing is empty'];
        }

        $violations = [];
        $pattern = '~(?:->|::)' . \preg_quote(self::CALL, '~') . '~';

        foreach ($scanned as $path) {
            foreach (\explode("\n", $read($path)) as $index => $line) {
                $code = \mb_ltrim($line);

                if (\preg_match($pattern, $code) === 1 && !\str_starts_with($code, '//') && !\str_starts_with($code, '*') && !\str_starts_with($code, '/*')) {
                    $violations[] = \sprintf('%s:%d calls the loose equality assertion; %s', $path, $index + 1, self::FIX);
                }
            }
        }

        return $violations;
    }

    private static function inScope(string $path): bool
    {
        if (!\str_ends_with($path, '.php') || \str_contains($path, 'vendor/')) {
            return false;
        }

        return \array_any(self::SCOPE_DIRECTORIES, static fn(string $directory): bool => \str_starts_with($path, $directory . '/'));
    }
}
