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

            if ($language === 'hash-or-none' && !self::hasShellShebang($contents)) {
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
            $extension === '' => 'hash-or-none',
            default => null,
        };
    }

    private static function hasShellShebang(string $contents): bool
    {
        return \preg_match('~\A#![^\n]*\b(?:ba|z|da)?sh\b~', $contents) === 1;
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
        $comments = [];
        $length = \mb_strlen($contents);
        $line = 1;
        $index = 0;

        while ($index < $length) {
            $char = $contents[$index];
            $pair = \mb_substr($contents, $index, 2);

            if ($pair === '--' || $pair === '/*') {
                $end = $pair === '--' ? \mb_strpos($contents, "\n", $index) : \mb_strpos($contents, '*/', $index + 2);
                $end = $end === false ? $length : $end + ($pair === '/*' ? 2 : 0);
                $text = \mb_substr($contents, $index, $end - $index);
                $comments[] = [$line, $text];
                $line += \mb_substr_count($text, "\n");
                $index = $end;

                continue;
            }

            if ($char === "'" || $char === '"') {
                $end = \mb_strpos($contents, $char, $index + 1);
                $end = $end === false ? $length : $end + 1;
                $line += \mb_substr_count($contents, "\n", $index, $end - $index);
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
     * Finds `#` comments line by line: a `#` at the start of a line or after whitespace, outside quotes.
     *
     * @return list<array{int, string}>
     */
    private static function hashComments(string $contents): array
    {
        $comments = [];

        foreach (\explode("\n", $contents) as $index => $text) {
            $start = self::hashCommentStart($text);

            if ($start !== null) {
                $comments[] = [$index + 1, \mb_substr($text, $start)];
            }
        }

        return $comments;
    }

    private static function hashCommentStart(string $line): ?int
    {
        $quote = null;
        $length = \mb_strlen($line);

        for ($index = 0; $index < $length; $index++) {
            $char = $line[$index];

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
            } elseif ($char === '#' && ($index === 0 || \ctype_space($line[$index - 1]))) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @return list<array{int, string}> each ID's line offset within the text, and the ID
     */
    private static function ids(string $text): array
    {
        $pattern = '~(?<![A-Za-z0-9_])(?:' . \implode('|', self::TEAM_KEYS) . ')-\d+(?![A-Za-z0-9_])~';

        if (\preg_match_all($pattern, $text, $matches, \PREG_OFFSET_CAPTURE) === 0) {
            return [];
        }

        return \array_map(
            static fn(array $match): array => [\mb_substr_count($text, "\n", 0, $match[1]), $match[0]],
            $matches[0],
        );
    }
}
