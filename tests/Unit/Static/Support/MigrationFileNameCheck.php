<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

/**
 * Migration files are named `{timestamp}_{action}_{schema}_{table}.php`: a `YYYY_MM_DD_HHMMSS` timestamp, a verb from
 * the list below and a snake_case subject.
 */
final class MigrationFileNameCheck
{
    public const string DIRECTORY = 'database/migrations';

    public const array ACTIONS = [
        'add', 'adopt', 'align', 'alter', 'convert', 'create', 'drop', 'enable', 'expand', 'fix', 'grant', 'harden',
        'make', 'match', 'null', 'rebuild', 'recreate', 'remove', 'rename', 'replace', 'seed', 'update', 'widen', 'zero',
    ];

    // intentional: the seven-digit time part predates this check; migrations are never renamed once run
    public const array NONCONFORMING = [
        '2025_12_23_1900115_adopt_utils_helper_functions.php',
    ];

    public const string FIX = 'name it {YYYY_MM_DD_HHMMSS}_{action}_{schema}_{table}.php with an action from MigrationFileNameCheck::ACTIONS';

    /**
     * @param list<string> $paths repo-relative paths to scan
     *
     * @return list<string> offending paths, each with the fix
     */
    public static function violations(array $paths): array
    {
        $migrations = \array_values(\array_filter($paths, static fn(string $path): bool => \str_starts_with($path, self::DIRECTORY . '/')));

        if ($migrations === []) {
            return ['the file listing is empty'];
        }

        $pattern = '~^\d{4}_\d{2}_\d{2}_\d{6}_(?:' . \implode('|', self::ACTIONS) . ')_[a-z0-9]+(?:_[a-z0-9]+)*\.php$~';
        $violations = [];

        foreach ($migrations as $path) {
            $name = \basename($path);

            if (\preg_match($pattern, $name) !== 1 && !\in_array($name, self::NONCONFORMING, true)) {
                $violations[] = \sprintf('%s does not match the migration naming; %s', $path, self::FIX);
            }
        }

        return $violations;
    }
}
