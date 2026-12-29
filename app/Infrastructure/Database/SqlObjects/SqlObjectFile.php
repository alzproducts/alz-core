<?php

declare(strict_types=1);

namespace App\Infrastructure\Database\SqlObjects;

final readonly class SqlObjectFile
{
    /**
     * @param string $hash covers the file and every file it depends on
     * @param list<string> $dependencies names of the other files' objects its SQL reads
     */
    public function __construct(
        public SqlObjectKind $kind,
        public string $name,
        public string $sql,
        public string $hash,
        public array $dependencies,
    ) {}

    public function path(): string
    {
        return $this->kind->path($this->name);
    }
}
