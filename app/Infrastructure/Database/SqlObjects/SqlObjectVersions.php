<?php

declare(strict_types=1);

namespace App\Infrastructure\Database\SqlObjects;

use Illuminate\Database\ConnectionInterface;

final readonly class SqlObjectVersions
{
    private const string TABLE = 'utils.sql_object_versions';

    public function __construct(private ConnectionInterface $connection) {}

    /**
     * @return array<string, array{oid: int, hash: string}> the object last created from each file, keyed by name
     */
    public function all(): array
    {
        /** @var list<object{name: string, oid: int, hash: string}> $rows */
        $rows = $this->connection->select('SELECT name, oid::bigint AS oid, hash FROM ' . self::TABLE);
        $versions = [];

        foreach ($rows as $row) {
            $versions[$row->name] = ['oid' => $row->oid, 'hash' => $row->hash];
        }

        return $versions;
    }

    /**
     * @param array<string, array{oid: int, hash: string}> $versions
     */
    public function replaceAll(array $versions): void
    {
        $this->connection->table(self::TABLE)->delete();
        $this->connection->table(self::TABLE)->insert(\array_map(
            static fn(string $name, array $version): array => ['name' => $name, ...$version],
            \array_keys($versions),
            $versions,
        ));
    }
}
