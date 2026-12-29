<?php

declare(strict_types=1);

namespace App\Infrastructure\Database\SqlObjects;

enum SqlObjectKind: string
{
    case View = 'view';
    case Function = 'function';

    public function path(string $name): string
    {
        return "database/{$this->value}s/{$name}.sql";
    }
}
