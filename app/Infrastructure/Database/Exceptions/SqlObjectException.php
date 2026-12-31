<?php

declare(strict_types=1);

namespace App\Infrastructure\Database\Exceptions;

use LogicException;
use PDOException;

final class SqlObjectException extends LogicException
{
    public static function misnamedFile(string $path): self
    {
        return new self("{$path}: name the file <schema>.<name>.sql, with a schema SqlObjectFolder::SCHEMAS lists.");
    }

    public static function undeclaredValue(string $path, string $value): self
    {
        return new self("{$path}: {{$value}} has no \"-- value {$value} = …\" line.");
    }

    public static function duplicateName(string $path, string $otherPath): self
    {
        return new self("{$path}: {$otherPath} already defines that name.");
    }

    /** @param list<string> $names */
    public static function cycle(array $names): self
    {
        return new self('SQL objects depend on each other in a cycle: ' . \implode(', ', $names) . '.');
    }

    public static function failedFile(string $path, PDOException $e): self
    {
        return new self("{$path}: {$e->getMessage()}", 0, $e);
    }

    public static function failedDrop(string $identity, PDOException $e): self
    {
        return new self("Cannot drop {$identity}: {$e->getMessage()}", 0, $e);
    }

    public static function missingObject(string $path): self
    {
        return new self("{$path}: the file must create exactly the one object it is named after.");
    }

    public static function untracked(string $name, string $path): self
    {
        return new self("{$name} was not created from its own file: its SQL belongs in {$path}.");
    }
}
