<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

final class UniqueJobAssertionCheck
{
    public const string FIX = 'cache lock contention makes a push assertion on a ShouldBeUnique job flaky under parallel workers; assert a Mockery expectation (the dispatcher contract or a logger) instead';

    private const string ASSERTION = '/\b(?:Queue|Bus)::(?:assertPushed(?:On|Times)?|assertDispatched(?:Times|Sync|AfterResponse)?)\(\s*(?:(?:\'[^\']*\'|"[^"]*"|\$\w+)\s*,\s*)?(\\\\?[\w\\\\]+)::class/';

    /**
     * @param list<string>              $paths    repo-relative test paths
     * @param callable(string): string  $read     reads a repo-relative path
     * @param callable(string): bool    $isUnique whether a fully qualified class is a ShouldBeUnique job
     *
     * @return list<string> offending assertions, each with the fix
     */
    public static function violations(array $paths, callable $read, callable $isUnique): array
    {
        if ($paths === []) {
            return ['the file listing is empty'];
        }

        $violations = [];

        foreach ($paths as $path) {
            $content = $read($path);
            \preg_match_all(self::ASSERTION, $content, $matches, \PREG_OFFSET_CAPTURE);

            foreach ($matches[1] as [$name, $offset]) {
                $class = self::resolve($name, $content);

                if ($isUnique($class)) {
                    // intentional: PREG_OFFSET_CAPTURE gives a byte offset, and mb_strcut cuts by bytes
                    $line = \mb_substr_count(\mb_strcut($content, 0, $offset), "\n") + 1;
                    $violations[] = \sprintf('%s:%d asserts a push of ShouldBeUnique %s; %s', $path, $line, $class, self::FIX);
                }
            }
        }

        return $violations;
    }

    private static function resolve(string $name, string $content): string
    {
        if (\str_starts_with($name, '\\')) {
            return \mb_substr($name, 1);
        }

        $head = \explode('\\', $name, 2);

        if (\preg_match('/^use\s+([\w\\\\]+\\\\' . \preg_quote($head[0], '/') . ');/m', $content, $use) === 1
            || \preg_match('/^use\s+([\w\\\\]+)\s+as\s+' . \preg_quote($head[0], '/') . ';/m', $content, $use) === 1) {
            return $use[1] . (isset($head[1]) ? '\\' . $head[1] : '');
        }

        $namespace = \preg_match('/^namespace\s+([\w\\\\]+);/m', $content, $ns) === 1 ? $ns[1] . '\\' : '';

        return $namespace . $name;
    }
}
