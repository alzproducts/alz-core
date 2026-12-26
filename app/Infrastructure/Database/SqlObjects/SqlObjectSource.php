<?php

declare(strict_types=1);

namespace App\Infrastructure\Database\SqlObjects;

use App\Infrastructure\Database\Exceptions\SqlObjectException;

final readonly class SqlObjectSource
{
    private const string VALUE_LINE = '/^-- value ([A-Z][A-Z0-9_]*) = (.+)$/m';

    private const string VALUE_NAME = '/\{([A-Z][A-Z0-9_]*)\}/';

    private const string COMMENT_OR_STRING = "~--[^\n]*|/\\*.*?\\*/|'(?:[^']|'')*'~s";

    private const string QUALIFIED_NAME = '/(?<![\w.])[a-z_]\w*\.[a-z_]\w*/';

    public function __construct(
        public SqlObjectKind $kind,
        public string $name,
        public string $contents,
    ) {}

    public function path(): string
    {
        return $this->kind->path($this->name);
    }

    /**
     * @param array<string, SqlObjectFile> $dependencies the files it reads, keyed by name
     *
     * @throws SqlObjectException
     */
    public function file(array $dependencies): SqlObjectFile
    {
        $hashes = \array_column($dependencies, 'hash');
        \sort($hashes);

        return new SqlObjectFile(
            $this->kind,
            $this->name,
            $this->sql(),
            \hash('sha256', \implode("\n", [$this->contents, ...$hashes])),
            \array_keys($dependencies),
        );
    }

    /**
     * @param list<string> $names
     *
     * @return list<string> the other names its SQL reads
     */
    public function namesRead(array $names): array
    {
        // intentional: a COMMENT ON text names objects its view does not read, which would make false cycles.
        $code = (string) \preg_replace(self::COMMENT_OR_STRING, '', $this->contents);
        \preg_match_all(self::QUALIFIED_NAME, $code, $read);

        return \array_values(\array_diff(\array_intersect($names, $read[0]), [$this->name]));
    }

    /**
     * @throws SqlObjectException
     */
    private function sql(): string
    {
        \preg_match_all(self::VALUE_LINE, $this->contents, $lines);
        $values = \array_combine($lines[1], $lines[2]);

        return (string) \preg_replace_callback(
            self::VALUE_NAME,
            fn(array $match): string => $values[$match[1]] ?? throw SqlObjectException::undeclaredValue($this->path(), $match[1]),
            $this->contents,
        );
    }
}
