<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * A content-addressed store of read-only executables that have already been executed once, shared by every test and
 * ParaTest worker. macOS checks a new file on its first exec (about 0.3s under load); a symlink to a file that has run
 * skips the check. Entries have no write bits, so a writer that follows a link fails instead of corrupting the store.
 */
final class WarmExecutables
{
    /** Absolute path of a read-only, already-executed file holding $contents with $mode's execute bits and no write bits. */
    public static function path(string $contents, int $mode = 0o555, ?string $store = null): string
    {
        $mode &= 0o555;
        $store = self::store($store ?? \sys_get_temp_dir() . '/alz-warm-exec');
        $entry = "{$store}/" . \hash('sha256', \sprintf('%o', $mode) . "\0{$contents}");

        if (!self::holds($entry, $contents, $mode)) {
            self::publish($entry, $contents, $mode);
        }

        return $entry;
    }

    /** Symlinks $link to path($contents, $mode). */
    public static function link(string $contents, string $link, int $mode = 0o555, ?string $store = null): void
    {
        if (!\symlink(self::path($contents, $mode, $store), $link)) {
            throw new RuntimeException("cannot link {$link} into the warm executable store");
        }
    }

    /**
     * intentional: fails closed. Every test executes what this store holds, so a directory another user owns or could
     * write is refused rather than trusted (COR-406/D7).
     */
    private static function store(string $dir): string
    {
        if (!\is_dir($dir) && !self::quietly(static fn(): bool => \mkdir($dir, 0o700)) && !\is_dir($dir)) {
            throw new RuntimeException("cannot create the warm executable store {$dir}");
        }

        \clearstatcache(true, $dir);
        $stat = \lstat($dir);

        if ($stat === false || \is_link($dir) || ($stat['mode'] & 0o170000) !== 0o040000) {
            throw new RuntimeException("the warm executable store {$dir} is not a directory");
        }

        if ($stat['uid'] !== \posix_geteuid() || ($stat['mode'] & 0o777) !== 0o700) {
            throw new RuntimeException(\sprintf('refusing the warm executable store %s: owner %d mode %o, expected owner %d mode 700', $dir, $stat['uid'], $stat['mode'] & 0o777, \posix_geteuid()));
        }

        return $dir;
    }

    private static function holds(string $file, string $contents, int $mode): bool
    {
        \clearstatcache(true, $file);
        $stat = self::quietly(static fn(): array|false => \lstat($file));

        return $stat !== false
            && ($stat['mode'] & 0o170000) === 0o100000
            && ($stat['mode'] & 0o777) === $mode
            && \hash_file('sha256', $file) === \hash('sha256', $contents);
    }

    /**
     * Runs $operation with its PHP warnings dropped: a missing entry and a store another worker created first are expected.
     *
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    private static function quietly(callable $operation): mixed
    {
        \set_error_handler(static fn(): bool => true);

        try {
            return $operation();
        } finally {
            \restore_error_handler();
        }
    }

    private static function publish(string $entry, string $contents, int $mode): void
    {
        $temp = "{$entry}." . \bin2hex(\random_bytes(6)) . '.tmp';

        try {
            // intentional: '8bit' counts bytes; Pint's mb_str_functions fixer turns a plain strlen() into a character count.
            if (\file_put_contents($temp, $contents) !== \mb_strlen($contents, '8bit')) {
                throw new RuntimeException("cannot write {$temp}");
            }

            // intentional: execute-only, so the warm-up exec pays the first-exec check but the interpreter cannot read the script and runs none of it.
            // Root reads any file, so as root the exec would run the script: skip the warm-up there.
            if (\posix_geteuid() !== 0) {
                \chmod($temp, 0o100);
                (new Process([$temp], \dirname($temp)))->run();
            }

            \chmod($temp, $mode);

            if (!self::holds($temp, $contents, $mode) || !\rename($temp, $entry)) {
                throw new RuntimeException("cannot publish {$entry}");
            }
        } finally {
            if (\file_exists($temp)) {
                \unlink($temp);
            }
        }
    }
}
