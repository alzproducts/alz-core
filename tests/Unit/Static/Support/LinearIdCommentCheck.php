<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

/**
 * Finds Linear issue IDs in code comments. An ID points at tracker state that changes or disappears,
 * so a comment must carry its rationale itself. String literals are not comments and are never flagged.
 */
final class LinearIdCommentCheck
{
    /** Every team key in the Linear workspace; add a key here when a team is created. */
    public const array TEAM_KEYS = ['ADM', 'AGN', 'CON', 'COR', 'SAN', 'SHP'];

    public const string FIX = 'delete the ID or reword the comment so its rationale stands without it';

    private const array HASH_COMMENT_EXTENSIONS = ['sh', 'bash', 'yml', 'yaml', 'jq', 'mk'];

    /** A harness `sync` writes these files verbatim, so their comments are fixed in the harness, never here. */
    public const array HARNESS_VENDORED_PATHS = ['.github/workflows/conflict-label.yml', '.github/scripts/conflict-label.sh'];

    private const string HARNESS_VENDORED_HEADER = '{\A(?:#![^\n]*\n)?# Vendored by ~/\.agents/bin/}';

    /**
     * @param list<string> $paths repo-relative paths to scan
     * @param callable(string): string $read
     *
     * @return list<string> `file:line` offenders with the matched ID and the fix
     */
    public static function violations(array $paths, callable $read): array
    {
        $paths = \array_values(\array_filter($paths, static fn(string $path): bool => !\str_starts_with($path, 'vendor/') && !\str_contains($path, '/vendor/')));

        if ($paths === []) {
            return ['the file listing is empty'];
        }

        $violations = [];

        foreach ($paths as $path) {
            $language = self::language($path);

            if ($language === null) {
                continue;
            }

            $contents = $read($path);

            if (\in_array($path, self::HARNESS_VENDORED_PATHS, true) && \preg_match(self::HARNESS_VENDORED_HEADER, $contents) === 1) {
                continue;
            }

            if ($language === 'extensionless') {
                $language = self::shebangLanguage($contents);
            }

            if ($language === null) {
                continue;
            }

            foreach (self::comments($language, $contents) as [$line, $text]) {
                foreach (self::ids($text) as [$offset, $id]) {
                    $violations[] = \sprintf('%s:%d holds Linear issue ID %s in a comment; %s', $path, $line + $offset, $id, self::FIX);
                }
            }
        }

        return $violations;
    }

    private static function language(string $path): ?string
    {
        $name = \basename($path);
        $extension = \pathinfo($name, \PATHINFO_EXTENSION);

        return match (true) {
            $extension === 'php' => 'php',
            $extension === 'sql' => 'sql',
            $name === 'Makefile', \in_array($extension, self::HASH_COMMENT_EXTENSIONS, true) => 'hash',
            $extension === '' => 'extensionless',
            default => null,
        };
    }

    private static function shebangLanguage(string $contents): ?string
    {
        return match (true) {
            \preg_match('~\A#![^\n]*\bphp\b~', $contents) === 1 => 'php',
            \preg_match('~\A#![^\n]*\b(?:ba|z|da)?sh\b~', $contents) === 1 => 'hash',
            default => null,
        };
    }

    /**
     * @return list<array{int, string}> each comment's starting line and text
     */
    private static function comments(string $language, string $contents): array
    {
        return match ($language) {
            'php' => self::phpComments($contents),
            'sql' => self::sqlComments($contents),
            default => self::hashComments($contents),
        };
    }

    /**
     * @return list<array{int, string}>
     */
    private static function phpComments(string $contents): array
    {
        $comments = [];

        foreach (\token_get_all($contents) as $token) {
            if (\is_array($token) && \in_array($token[0], [\T_COMMENT, \T_DOC_COMMENT], true)) {
                $comments[] = [$token[2], $token[1]];
            }
        }

        return $comments;
    }

    /**
     * Splits SQL into `--` and `/* *\/` comments, skipping single-quoted strings and double-quoted identifiers.
     *
     * @return list<array{int, string}>
     */
    private static function sqlComments(string $contents): array
    {
        $chars = \mb_str_split($contents);
        $length = \count($chars);
        $comments = [];
        $line = 1;
        $index = 0;

        while ($index < $length) {
            $char = $chars[$index];
            $pair = $char . ($chars[$index + 1] ?? '');

            if ($pair === '--' || $pair === '/*') {
                $close = $pair === '--' ? ["\n"] : ['*', '/'];
                $end = self::indexOf($chars, $close, $index + 2);
                $end = $end === null ? $length : $end + ($pair === '/*' ? 2 : 0);
                $text = \implode('', \array_slice($chars, $index, $end - $index));
                $comments[] = [$line, $text];
                $line += \mb_substr_count($text, "\n");
                $index = $end;

                continue;
            }

            if ($char === "'" || $char === '"') {
                $end = self::indexOf($chars, [$char], $index + 1);
                $end = $end === null ? $length : $end + 1;
                $line += \mb_substr_count(\implode('', \array_slice($chars, $index, $end - $index)), "\n");
                $index = $end;

                continue;
            }

            if ($char === "\n") {
                $line++;
            }

            $index++;
        }

        return $comments;
    }

    /**
     * @param list<string> $chars
     * @param list<string> $needle
     */
    private static function indexOf(array $chars, array $needle, int $from): ?int
    {
        $last = \count($chars) - \count($needle);

        for ($index = $from; $index <= $last; $index++) {
            if (\array_slice($chars, $index, \count($needle)) === $needle) {
                return $index;
            }
        }

        return null;
    }

    /**
     * Finds `#` comments line by line, outside quotes: a `#` after whitespace or at the start of a line,
     * where a Makefile recipe's `@`, `-` or `+` prefix still counts as the start.
     *
     * @return list<array{int, string}>
     */
    private static function hashComments(string $contents): array
    {
        $comments = [];

        foreach (\explode("\n", $contents) as $index => $text) {
            $chars = \mb_str_split($text);
            $start = self::hashCommentStart($chars);

            if ($start !== null) {
                $comments[] = [$index + 1, \implode('', \array_slice($chars, $start))];
            }
        }

        return $comments;
    }

    /**
     * @param list<string> $chars one line's characters
     */
    private static function hashCommentStart(array $chars): ?int
    {
        $quote = null;
        $length = \count($chars);

        for ($index = 0; $index < $length; $index++) {
            $char = $chars[$index];

            if ($quote !== null) {
                if ($char === '\\' && $quote === '"') {
                    $index++;
                } elseif ($char === $quote) {
                    $quote = null;
                }

                continue;
            }

            if ($char === "'" || $char === '"') {
                $quote = $char;
            } elseif ($char === '#' && ($index === 0 || \ctype_space($chars[$index - 1]) || self::onlyRecipePrefix($chars, $index))) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param list<string> $chars
     */
    private static function onlyRecipePrefix(array $chars, int $index): bool
    {
        return \preg_match('~\A\s*[@+-]+\z~u', \implode('', \array_slice($chars, 0, $index))) === 1;
    }

    /**
     * @return list<array{int, string}> each ID's line offset within the text, and the ID
     */
    private static function ids(string $text): array
    {
        $pattern = '~(?<![A-Za-z0-9_])(?:' . \implode('|', self::TEAM_KEYS) . ')-\d+(?![A-Za-z0-9_])~';
        $ids = [];

        foreach (\explode("\n", $text) as $offset => $line) {
            \preg_match_all($pattern, $line, $matches);

            foreach ($matches[0] as $id) {
                $ids[] = [$offset, $id];
            }
        }

        return $ids;
    }
}
