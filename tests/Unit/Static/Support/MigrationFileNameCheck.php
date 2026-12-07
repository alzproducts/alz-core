<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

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

    /** Schema resets clear migration records by matching the schema name, so a migration must carry its schema. */
    public const array SCHEMAS = [
        'access', 'auth', 'catalog', 'checkout', 'config', 'customer_service', 'linnworks', 'marketing', 'operations',
        'public', 'public_ingest', 'quickbooks', 'realtime', 'reporting', 'reviews_io', 'shopwired', 'utils',
    ];

    // intentional: renaming migrations that have run breaks the migrations table, so names before this cutoff are exempt
    public const string SCHEMA_REQUIRED_FROM = '2026_12_08_000000';

    public const string FIX = 'name it {YYYY_MM_DD_HHMMSS}_{action}_{schema}_{table}.php with an action from MigrationFileNameCheck::ACTIONS and a schema from MigrationFileNameCheck::SCHEMAS';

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

        $actions = '(?:' . \implode('|', self::ACTIONS) . ')';
        $pattern = '~^\d{4}_\d{2}_\d{2}_\d{6}_' . $actions . '_[a-z0-9]+(?:_[a-z0-9]+)*\.php$~';
        $schemaPattern = '~^\d{4}_\d{2}_\d{2}_\d{6}_' . $actions . '_(?:' . \implode('|', self::SCHEMAS) . ')_~';
        $violations = [];

        foreach ($migrations as $path) {
            $name = \basename($path);
            $needsSchema = \strcmp(\mb_substr($name, 0, \mb_strlen(self::SCHEMA_REQUIRED_FROM)), self::SCHEMA_REQUIRED_FROM) >= 0;
            $conforms = \preg_match($pattern, $name) === 1 && (! $needsSchema || \preg_match($schemaPattern, $name) === 1);

            if (! $conforms && !\in_array($name, self::NONCONFORMING, true)) {
                $violations[] = \sprintf('%s does not match the migration naming; %s', $path, self::FIX);
            }
        }

        return $violations;
    }
}
