<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

/**
 * No test builds a Faker generator with the Faker factory: a discarded generator reseeds the global mt_rand state.
 * PHPStan covers app/ and database/ through `alz.noFakerFactoryCreate`; it does not analyse tests/.
 */
final class FakerFactoryCreateCheck
{
    // intentional: built by concatenation so this file does not itself contain the class name
    public const string FACTORY = 'Faker\\' . 'Factory';

    public const string FIX = 'take a seeded Faker from the container: $this->app->make(Generator::class, [\'locale\' => ...])';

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

        foreach ($scanned as $path) {
            foreach (\explode("\n", $read($path)) as $index => $line) {
                $code = \mb_ltrim($line);

                if (\str_contains($code, self::FACTORY) && !\str_starts_with($code, '//') && !\str_starts_with($code, '*') && !\str_starts_with($code, '/*')) {
                    $violations[] = \sprintf('%s:%d uses the Faker factory; %s', $path, $index + 1, self::FIX);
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
