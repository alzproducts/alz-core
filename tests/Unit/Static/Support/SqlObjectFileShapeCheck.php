<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

final class SqlObjectFileShapeCheck
{
    private const string AGENT_ROLE = 'agent_readonly';

    private const string COMMENT_OR_TEXT = "~--[^\n]*|/\\*.*?\\*/|\\$(\\w*)\\$.*?\\$\\1\\$|'(?:[^']|'')*'~s";

    /** One letter per statement, so the order is a pattern too: create, comments, revoke, grants. */
    private const string ORDER = '/^CN*RG*$/';

    /**
     * @param array<string, string> $contents SQL file contents keyed by repo-relative path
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
            $sql = (string) \preg_replace(self::COMMENT_OR_TEXT, '', $content);

            if (\preg_match(self::ORDER, self::statementLetters($sql, \basename($path, '.sql'))) !== 1) {
                $violations[] = \sprintf('%s must hold a plain CREATE, then any COMMENT ON its object, then REVOKE ALL ON its object FROM PUBLIC, anon, authenticated, service_role, then each GRANT on it', $path);
            }

            if (\mb_stripos($sql, self::AGENT_ROLE) !== false) {
                $violations[] = \sprintf('%s names %s: its access belongs in database/agent-read/grants.sql', $path, self::AGENT_ROLE);
            }
        }

        return $violations;
    }

    private static function statementLetters(string $sql, string $name): string
    {
        $object = '(?:(?:FUNCTION|TABLE)\s+)?' . \preg_quote($name, '/') . '(?:\s*\([^)]*\))?';
        $patterns = [
            'C' => '/^CREATE\s+(?:VIEW|FUNCTION)\s+' . \preg_quote($name, '/') . '\b/i',
            'N' => '/^COMMENT\s+ON\s+(?:VIEW|FUNCTION|COLUMN)\s+' . \preg_quote($name, '/') . '\b/i',
            'R' => "/^REVOKE\\s+ALL\\s+ON\\s+{$object}\\s+FROM\\s+PUBLIC,\\s*anon,\\s*authenticated,\\s*service_role$/i",
            'G' => "/^GRANT\\s[^;]*\\sON\\s+{$object}\\s+TO\\s/i",
        ];
        $statements = \array_filter(\array_map(\mb_trim(...), \explode(';', $sql)), static fn(string $statement): bool => $statement !== '');

        return \implode('', \array_map(
            static fn(string $statement): string => \array_find_key($patterns, static fn(string $pattern): bool => \preg_match($pattern, $statement) === 1) ?? '?',
            $statements,
        ));
    }
}
