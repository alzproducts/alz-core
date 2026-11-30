<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

use PhpToken;

/**
 * A `realtime.messages` policy whose USING calls `realtime.topic()` also compares the row's `topic` with it:
 * `realtime.topic()` is the topic the session joined, so on its own it admits rows stored on every topic.
 *
 * A policy name is judged by the last migration, by filename, that holds a CREATE POLICY for it or an ALTER POLICY
 * with USING. Every such statement in that file is judged; earlier files are replaced. A name that is not literal is
 * always judged. Not seen: SQL assembling the table name or the USING expression at run time. Not proven: that the
 * comparison is joined with AND.
 */
final class RealtimePolicyTopicCheck
{
    public const string MIGRATIONS_DIR = 'database/migrations/';

    private const string STATEMENT = '/\b(?<verb>CREATE|ALTER)\s+POLICY\s+(?<name>(?:(?!\bPOLICY\b|;)[^\n])+?)\s+ON\s+"?realtime"?\s*\.\s*"?messages"?(?![\w$])/i';

    private const string SEGMENT_END = '/;|\b(?:CREATE|ALTER|DROP)\s+POLICY\b|\bDB::/i';

    private const string TOPIC_CALL = '"?realtime"?\s*\.\s*"?topic"?\s*\(\s*\)';

    private const string ROW_TOPIC = '(?<![\w$."])(?:"?messages"?\s*\.\s*)?(?:"topic"|\btopic\b)';

    /**
     * @param list<string> $paths repo-relative paths; only those under MIGRATIONS_DIR are scanned
     * @param callable(string): string $read
     *
     * @return list<string>
     */
    public static function violations(array $paths, callable $read): array
    {
        if ($paths === []) {
            return ['the file listing is empty'];
        }

        $migrations = \array_values(\array_filter($paths, static fn(string $path): bool => \str_starts_with($path, self::MIGRATIONS_DIR)));

        if ($migrations === []) {
            return ['no migration in the listing'];
        }

        \sort($migrations);

        $statements = [];

        foreach ($migrations as $path) {
            $statements = [...$statements, ...self::statements($path, self::sql($read($path)))];
        }

        return self::judge($statements);
    }

    /**
     * @param list<array{path: string, name: string, literal: bool, using: string|null, decides: bool}> $statements in filename order
     *
     * @return list<string>
     */
    private static function judge(array $statements): array
    {
        $decidingPaths = [];

        foreach ($statements as $statement) {
            if ($statement['literal'] && $statement['decides']) {
                $decidingPaths[$statement['name']] = $statement['path'];
            }
        }

        $violations = [];

        foreach ($statements as $statement) {
            $replaced = $statement['literal'] && ($decidingPaths[$statement['name']] ?? null) !== $statement['path'];

            if (! $replaced && $statement['using'] !== null && self::admitsOtherTopics($statement['using'])) {
                $violations[] = "realtime.messages policy {$statement['name']} calls realtime.topic() without topic = realtime.topic() in {$statement['path']}";
            }
        }

        return $violations;
    }

    /**
     * The source without PHP or SQL comments, so a commented-out statement is neither judged nor a replacement.
     */
    private static function sql(string $source): string
    {
        $code = '';

        foreach (PhpToken::tokenize($source) as $token) {
            $code .= $token->is([T_COMMENT, T_DOC_COMMENT]) ? ' ' : $token->text;
        }

        $unescaped = \str_replace(["\\'", '\\"'], ["'", '"'], $code);

        return (string) \preg_replace('~--[^\n]*|/\*.*?\*/~s', ' ', $unescaped);
    }

    /**
     * @return list<array{path: string, name: string, literal: bool, using: string|null, decides: bool}>
     */
    private static function statements(string $path, string $sql): array
    {
        \preg_match_all(self::STATEMENT, $sql, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        $statements = [];

        foreach ($matches as $match) {
            // intentional: preg offsets are bytes, hence 8bit lengths here and mb_strcut below, never mb_substr.
            $using = self::usingExpression($sql, $match[0][1] + \mb_strlen($match[0][0], '8bit'));
            $statements[] = [
                'path' => $path,
                ...self::policyName($match['name'][0]),
                'using' => $using,
                'decides' => $using !== null || \strcasecmp($match['verb'][0], 'CREATE') === 0,
            ];
        }

        return $statements;
    }

    /**
     * Postgres folds an unquoted name to lower case and keeps a quoted one as written.
     *
     * @return array{name: string, literal: bool}
     */
    private static function policyName(string $written): array
    {
        if (\preg_match('/^"([^"${}]+)"$/', $written, $quoted) === 1) {
            return ['name' => $quoted[1], 'literal' => true];
        }

        if (\preg_match('/^[A-Za-z_]\w*$/', $written) === 1) {
            return ['name' => \mb_strtolower($written), 'literal' => true];
        }

        return ['name' => $written, 'literal' => false];
    }

    /**
     * The parenthesised USING expression of the statement continuing at `$from`, or null when it has none. An
     * expression whose parentheses never close runs to the end of the source.
     */
    private static function usingExpression(string $sql, int $from): ?string
    {
        $rest = \mb_strcut($sql, $from);
        $segment = \preg_split(self::SEGMENT_END, $rest, 2);
        $segment = $segment === false ? $rest : $segment[0];

        if (\preg_match('/\bUSING\s*\(/i', $segment, $using, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $expression = \mb_strcut($rest, $using[0][1] + \mb_strlen($using[0][0], '8bit') - 1);

        // Quoted strings are consumed whole, so a parenthesis inside one does not count.
        \preg_match_all("/'[^']*'|[()]/", $expression, $tokens, PREG_OFFSET_CAPTURE);

        $depth = 0;

        foreach ($tokens[0] as [$token, $offset]) {
            $depth += match ($token) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };

            if ($depth === 0) {
                return \mb_strcut($expression, 0, $offset + 1);
            }
        }

        return $expression;
    }

    private static function admitsOtherTopics(string $using): bool
    {
        $code = (string) \preg_replace("/'[^']*'/", "''", $using);

        $comparison = '/' . self::ROW_TOPIC . '\s*=\s*' . self::TOPIC_CALL
            . '|' . self::TOPIC_CALL . '\s*=\s*' . self::ROW_TOPIC . '(?![\w$.(])/i';

        return \preg_match('/' . self::TOPIC_CALL . '/i', $code) === 1 && \preg_match($comparison, $code) !== 1;
    }
}
