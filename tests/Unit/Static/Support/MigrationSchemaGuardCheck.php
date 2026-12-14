<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

final class MigrationSchemaGuardCheck
{
    // intentional: these migrations have run everywhere; qualifying them risks a fresh database differing from production
    public const array UNQUALIFIED_TABLES = [
        '0001_01_01_000001_create_cache_table.php',
        '0001_01_01_000002_create_jobs_table.php',
        '2026_03_12_004426_create_sync_cursors_table.php',
    ];

    public const string TABLE_FIX = 'schema-qualify the table in Schema::create() and Schema::table(), for example \'shopwired.orders\': an unqualified table lands in whichever schema search_path resolves first';

    public const string CREATE_FIX = 'guard CREATE SCHEMA with a pg_namespace check: migrations re-run on make db-reset-full';

    public const string DROP_FIX = 'revoke the schema\'s grants before DROP SCHEMA ... CASCADE in down()';

    public const string REALTIME_FIX = 'never create realtime schema objects: Supabase\'s realtime-migrate owns them, and a missing one must fail the migration';

    private const string REALTIME_CREATE = '/\\bCREATE\\s+(?:OR\\s+REPLACE\\s+)?(?:UNLOGGED\\s+|MATERIALIZED\\s+)?(?:SCHEMA|TABLE|VIEW|FUNCTION|PROCEDURE|SEQUENCE|TYPE)\\s+(?:IF\\s+NOT\\s+EXISTS\\s+)?"?realtime"?\\b|Schema::create\\(\\s*([\'"])realtime\\./i';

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

            if (\preg_match('/\bDROP\s+SCHEMA\b/i', $content) === 1 && \preg_match('/\bREVOKE\b/i', $content) !== 1) {
                $violations[] = \sprintf('%s: %s', $path, self::DROP_FIX);
            }

            if (\preg_match(self::REALTIME_CREATE, $content) === 1) {
                $violations[] = \sprintf('%s: %s', $path, self::REALTIME_FIX);
            }
        }

        return $violations;
    }

    private static function hasUnqualifiedTable(string $content): bool
    {
        return \preg_match('/Schema::(?:connection\([^)]*\)->)?(?:create|table)\(\s*([\'"])[^\'".]+\1/', $content) === 1;
    }
}
