<?php

declare(strict_types=1);

namespace App\Infrastructure\Database\SqlObjects;

use App\Infrastructure\Database\Exceptions\SqlObjectException;
use Illuminate\Database\Connection;
use PDOException;

/**
 * Drops and re-creates each view and function whose file, or a file it depends on, changed since it was last created.
 */
final readonly class SqlObjectSynchroniser
{
    public function __construct(private SqlObjectFolder $folder) {}

    /**
     * @throws SqlObjectException
     */
    public function sync(Connection $connection): void
    {
        $files = $this->folder->files();
        $versions = new SqlObjectVersions($connection);
        $objects = new LiveSqlObjects($connection);
        $tracked = $versions->all();
        $live = $objects->all();
        self::refuseObjectsOutside($live, $tracked);

        $stale = self::staleFiles($files, self::currentHashes($tracked, $live));
        $replaced = $stale + \array_diff_key($tracked, $files);

        if ($replaced === []) {
            return;
        }

        self::drop($connection, \array_filter($live, static fn(LiveSqlObject $object): bool => isset($replaced[$object->name])));
        self::create($connection, $stale);
        $versions->replaceAll(self::createdVersions($files, $objects->all()));
    }

    /**
     * @param array<string, array{oid: int, hash: string}> $tracked
     * @param list<LiveSqlObject> $live
     *
     * @return array<string, string> the file hash of each object that is still the only one of its name, and the one the
     *                               step created
     */
    private static function currentHashes(array $tracked, array $live): array
    {
        $oids = [];

        foreach ($live as $object) {
            $oids[$object->name][] = $object->oid;
        }

        return \array_column(\array_map(
            static fn(string $name, array $version): array => [
                'name' => $name,
                'hash' => ($oids[$name] ?? []) === [$version['oid']] ? $version['hash'] : '',
            ],
            \array_keys($tracked),
            $tracked,
        ), 'hash', 'name');
    }

    /**
     * @param array<string, SqlObjectFile> $files dependencies first
     * @param array<string, string> $currentHashes
     *
     * @return array<string, SqlObjectFile>
     */
    private static function staleFiles(array $files, array $currentHashes): array
    {
        $stale = [];

        foreach ($files as $name => $file) {
            $isCurrent = ($currentHashes[$name] ?? null) === $file->hash
                && \array_intersect($file->dependencies, \array_keys($stale)) === [];

            if (! $isCurrent) {
                $stale[$name] = $file;
            }
        }

        return $stale;
    }

    /**
     * @param array<LiveSqlObject> $objects dependents first
     *
     * @throws SqlObjectException
     */
    private static function drop(Connection $connection, array $objects): void
    {
        foreach ($objects as $object) {
            try {
                $connection->getPdo()->exec("DROP {$object->kind->value} {$object->identity}");
            } catch (PDOException $e) {
                throw SqlObjectException::failedDrop($object->identity, $e);
            }
        }
    }

    /**
     * @param array<string, SqlObjectFile> $files dependencies first
     *
     * @throws SqlObjectException
     */
    private static function create(Connection $connection, array $files): void
    {
        foreach ($files as $file) {
            try {
                $connection->getPdo()->exec($file->sql);
            } catch (PDOException $e) {
                throw SqlObjectException::failedFile($file->path(), $e);
            }
        }
    }

    /**
     * @param array<string, SqlObjectFile> $files
     * @param list<LiveSqlObject> $live
     *
     * @return array<string, array{oid: int, hash: string}>
     *
     * @throws SqlObjectException
     */
    private static function createdVersions(array $files, array $live): array
    {
        self::refuseObjectsOutside($live, $files);

        return \array_map(static function (SqlObjectFile $file) use ($live): array {
            $created = \array_values(\array_filter($live, static fn(LiveSqlObject $object): bool => $object->name === $file->name));

            if (\count($created) !== 1 || $created[0]->kind !== $file->kind) {
                throw SqlObjectException::missingObject($file->path());
            }

            return ['oid' => $created[0]->oid, 'hash' => $file->hash];
        }, $files);
    }

    /**
     * @param list<LiveSqlObject> $live
     * @param array<string, mixed> $known keyed by name
     *
     * @throws SqlObjectException
     */
    private static function refuseObjectsOutside(array $live, array $known): void
    {
        foreach ($live as $object) {
            if (! isset($known[$object->name])) {
                throw SqlObjectException::untracked($object->name, $object->kind->path($object->name));
            }
        }
    }
}
