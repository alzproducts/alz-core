<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

final class MigrationSqlObjectReadCheck
{
    // intentional: earlier migrations created the views themselves, and a migration that has run is never edited
    public const string LAST_BEFORE_FILES = '2026_12_28_100000';

    // intentional: the lookbehind leaves a PHP decrement alone
    private const string SQL_COMMENT = '/(?<![\w)\]])--[^\n]*/';

    /**
     * @param array<string, string> $contents migration contents keyed by repo-relative path
     * @param list<string> $objectPaths repo-relative paths of the view and function files
     *
     * @return list<string> offending paths, each with the fix
     */
    public static function violations(array $contents, array $objectPaths): array
    {
        if ($contents === [] || $objectPaths === []) {
            return ['the file listing is empty'];
        }

        $violations = [];

        foreach ($contents as $path => $content) {
            if (\strcmp(\mb_substr(\basename($path), 0, \mb_strlen(self::LAST_BEFORE_FILES)), self::LAST_BEFORE_FILES) <= 0) {
                continue;
            }

            $code = (string) \preg_replace(self::SQL_COMMENT, '', MigrationSqlObjectCheck::withoutComments($content));

            foreach (self::named($code, $objectPaths) as $objectPath) {
                $violations[] = \sprintf('%s names %s, which a fresh build creates only after every migration: read its tables instead', $path, $objectPath);
            }
        }

        return $violations;
    }

    /**
     * @param list<string> $objectPaths
     *
     * @return list<string>
     */
    private static function named(string $code, array $objectPaths): array
    {
        return \array_values(\array_filter(
            $objectPaths,
            static fn(string $path): bool => \preg_match('/(?<![\w.])' . \preg_quote(\basename($path, '.sql'), '/') . '(?!\w)/', $code) === 1,
        ));
    }
}
