<?php

declare(strict_types=1);

namespace App\Infrastructure\Database\SqlObjects;

final readonly class LiveSqlObject
{
    /**
     * @param string $identity the quoted name, with a function's argument types, as DROP takes it
     * @param list<string> $dependencies identities of the objects Postgres will not drop before it
     */
    public function __construct(
        public SqlObjectKind $kind,
        public string $name,
        public string $identity,
        public int $oid,
        public array $dependencies,
    ) {}
}
