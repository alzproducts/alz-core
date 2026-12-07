<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

final class MigrationSchemaGuardCheck
{
    // intentional: these predate the check and have run everywhere; migrations are never edited once run
    public const array UNREVOKED_DROPS = [
        '2025_12_23_190001_adopt_utils_schema.php',
        '2025_12_23_190002_adopt_access_schema.php',
        '2025_12_23_190004_adopt_config_schema.php',
        '2026_01_11_033927_create_shopwired_schema.php',
    ];

    // intentional: Laravel's framework tables and sync_cursors predate the check and have run everywhere
    public const array UNQUALIFIED_TABLES = [
        '0001_01_01_000001_create_cache_table.php',
        '0001_01_01_000002_create_jobs_table.php',
        '2026_03_12_004426_create_sync_cursors_table.php',
    ];

    public const string TABLE_FIX = 'schema-qualify the table in Schema::create() and Schema::table(), for example \'shopwired.orders\': an unqualified table lands in whichever schema search_path resolves first';

    public const string CREATE_FIX = 'guard CREATE SCHEMA with a pg_namespace check: migrations re-run on make db-reset-full';

    public const string DROP_FIX = 'revoke the schema\'s grants before DROP SCHEMA ... CASCADE in down()';

    /**
     * @param array<string, string> $contents migration contents keyed by repo-relative path
     *
     * @return list<string> offending paths, each with the fix
     */
    public static function violations(array $contents): array
    {
        if ($contents === []) {
            return ['the file listing is empty'];
        }

        $violations = [];

        foreach ($contents as $path => $content) {
            if (self::hasUnqualifiedTable($content) && ! \in_array(\basename($path), self::UNQUALIFIED_TABLES, true)) {
                $violations[] = \sprintf('%s: %s', $path, self::TABLE_FIX);
            }

            if (\preg_match('/\bCREATE\s+SCHEMA\b/i', $content) === 1 && \mb_stripos($content, 'pg_namespace') === false) {
                $violations[] = \sprintf('%s: %s', $path, self::CREATE_FIX);
            }

            if (\preg_match('/\bDROP\s+SCHEMA\b/i', $content) === 1 && \preg_match('/\bREVOKE\b/i', $content) !== 1 && ! \in_array(\basename($path), self::UNREVOKED_DROPS, true)) {
                $violations[] = \sprintf('%s: %s', $path, self::DROP_FIX);
            }
        }

        return $violations;
    }

    private static function hasUnqualifiedTable(string $content): bool
    {
        return \preg_match('/Schema::(?:connection\([^)]*\)->)?(?:create|table)\(\s*([\'"])[^\'".]+\1/', $content) === 1;
    }
}
