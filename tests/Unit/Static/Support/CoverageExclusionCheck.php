<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

/**
 * A file excluded from one coverage config but not the others is measured by one gate and hidden from another.
 */
final class CoverageExclusionCheck
{
    /** the layer directory => its coverage config */
    public const array LAYER_CONFIGS = [
        'app/Domain/' => 'phpunit-domain.xml',
        'app/Application/' => 'phpunit-app.xml',
    ];

    private const array SHARED_CONFIGS = ['phpunit.xml', 'codecov.yml'];

    /**
     * @param callable(string): string $read
     * @param callable(string): bool $exists
     *
     * @return list<string>
     */
    public static function violations(callable $read, callable $exists): array
    {
        $excluded = [];
        foreach ([...self::SHARED_CONFIGS, ...\array_values(self::LAYER_CONFIGS)] as $config) {
            $excluded[$config] = self::excludedFiles($config, $read($config));
        }

        $files = \array_values(\array_unique(\array_merge(...\array_values($excluded))));
        if ($files === []) {
            return ['no config excludes a file: the parser no longer matches'];
        }

        \sort($files);
        $violations = [];
        foreach ($files as $file) {
            if (! $exists($file)) {
                $violations[] = "{$file} is excluded but does not exist; delete the entry";

                continue;
            }

            foreach (self::requiredConfigs($file) as $config) {
                if (! \in_array($file, $excluded[$config], true)) {
                    $violations[] = "{$file} is excluded elsewhere but not in {$config}";
                }
            }
        }

        return $violations;
    }

    /**
     * @return list<string>
     */
    private static function excludedFiles(string $config, string $content): array
    {
        $pattern = \str_ends_with($config, '.xml')
            ? '~<file>(?:\./)?(app/[^<]+\.php)</file>~'
            : '~^  - "(app/[^"*]+\.php)"$~m';

        \preg_match_all($pattern, $content, $matches);

        return $matches[1];
    }

    /**
     * @return list<string>
     */
    private static function requiredConfigs(string $file): array
    {
        foreach (self::LAYER_CONFIGS as $directory => $config) {
            if (\str_starts_with($file, $directory)) {
                return [$config, ...self::SHARED_CONFIGS];
            }
        }

        return [];
    }
}
