<?php

declare(strict_types=1);

namespace App\Infrastructure\Database\SqlObjects;

use Illuminate\Database\ConnectionInterface;

final readonly class LiveSqlObjects
{
    private const string LIVE = <<<'SQL'
        SELECT o.* FROM (
            SELECT 'view' AS kind, 'pg_class'::regclass AS class, c.oid, n.nspname || '.' || c.relname AS name,
                c.oid::regclass::text AS identity
            FROM pg_class c
            JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE c.relkind = 'v' AND n.nspname = ANY (string_to_array(?, ','))
            UNION ALL
            SELECT 'function', 'pg_proc'::regclass, p.oid, n.nspname || '.' || p.proname, p.oid::regprocedure::text
            FROM pg_proc p
            JOIN pg_namespace n ON n.oid = p.pronamespace
            WHERE p.prokind = 'f' AND p.prorettype <> 'trigger'::regtype AND n.nspname = ANY (string_to_array(?, ','))
        ) o
        WHERE NOT EXISTS (
            SELECT 1 FROM pg_depend e WHERE e.classid = o.class AND e.objid = o.oid AND e.deptype = 'e'
        )
        SQL;

    private const string DEPENDENCIES = <<<'SQL'
        SELECT coalesce(string_agg(DISTINCT dependency.identity, chr(10)), '')
        FROM pg_depend d
        LEFT JOIN pg_rewrite r ON d.classid = 'pg_rewrite'::regclass AND r.oid = d.objid
        LEFT JOIN pg_type t ON d.refclassid = 'pg_type'::regclass AND t.oid = d.refobjid AND t.typrelid <> 0
        JOIN live dependency
            ON dependency.class = CASE WHEN t.oid IS NULL THEN d.refclassid ELSE 'pg_class'::regclass END
            AND dependency.oid = coalesce(t.typrelid, d.refobjid)
        WHERE live.class = CASE WHEN r.oid IS NULL THEN d.classid ELSE 'pg_class'::regclass END
            AND live.oid = coalesce(r.ev_class, d.objid)
            AND live.identity <> dependency.identity
        SQL;

    public function __construct(private ConnectionInterface $connection) {}

    /**
     * @return list<LiveSqlObject> dependents first
     */
    public function all(): array
    {
        $objects = [];

        foreach ($this->rows() as $row) {
            $objects[$row->identity] = new LiveSqlObject(
                SqlObjectKind::from($row->kind),
                $row->name,
                $row->identity,
                $row->oid,
                \explode("\n", $row->dependencies),
            );
        }

        return \array_reverse(\array_values(DependencyOrder::dependenciesFirst(
            $objects,
            static fn(LiveSqlObject $object): array => $object->dependencies,
        )));
    }

    /**
     * @return list<object{kind: string, name: string, identity: string, oid: int, dependencies: string}>
     */
    private function rows(): array
    {
        $schemas = \implode(',', SqlObjectFolder::SCHEMAS);

        /** @var list<object{kind: string, name: string, identity: string, oid: int, dependencies: string}> */
        return $this->connection->select(
            'WITH live AS (' . self::LIVE . ') SELECT live.kind, live.name, live.identity, live.oid::bigint AS oid, ('
                . self::DEPENDENCIES . ') AS dependencies FROM live ORDER BY live.identity',
            [$schemas, $schemas],
        );
    }
}
