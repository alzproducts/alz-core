<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

/**
 * Every inline PHPStan suppression comment in the PHP source carries a parenthesised reason.
 */
final class PhpStanIgnoreReasonCheck
{
    // intentional: built by concatenation so this file does not itself contain a suppression tag
    public const string TAG = '@phpstan-' . 'ignore';

    public const array SCOPE_DIRECTORIES = ['app', 'database', 'routes', 'config', 'tests'];

    public const string FIX = 'add a reason in parentheses: ' . self::TAG . ' <identifier> (<reason>)';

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
        $reasonPattern = '~' . \preg_quote(self::TAG, '~') . '(?:-next-line|-line)?\b[^\n]*\([^)\s][^)]*\)~';

        foreach ($scanned as $path) {
            foreach (\explode("\n", $read($path)) as $index => $line) {
                if (\str_contains($line, self::TAG) && \preg_match($reasonPattern, $line) !== 1) {
                    $violations[] = \sprintf('%s:%d has no reason; %s', $path, $index + 1, self::FIX);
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
