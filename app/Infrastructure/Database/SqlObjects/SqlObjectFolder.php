<?php

declare(strict_types=1);

namespace App\Infrastructure\Database\SqlObjects;

use App\Infrastructure\Database\Exceptions\SqlObjectException;
use Illuminate\Filesystem\Filesystem;

final readonly class SqlObjectFolder
{
    /** The schemas whose every view and query function has a file. */
    public const array SCHEMAS = [
        'catalog',
        'checkout',
        'customer_service',
        'linnworks',
        'marketing',
        'operations',
        'quickbooks',
        'reviews_io',
        'shopwired',
    ];

    /**
     * @return array<string, SqlObjectFile> keyed by name, each after the files it depends on
     *
     * @throws SqlObjectException
     */
    public function files(): array
    {
        $sources = $this->sources();
        $names = \array_keys($sources);
        $ordered = DependencyOrder::dependenciesFirst(
            $sources,
            static fn(SqlObjectSource $source): array => $source->namesRead($names),
        );
        $files = [];

        foreach ($ordered as $name => $source) {
            $files[$name] = $source->file(\array_intersect_key($files, \array_flip($source->namesRead($names))));
        }

        return $files;
    }

    /**
     * @return array<string, SqlObjectSource>
     *
     * @throws SqlObjectException
     */
    private function sources(): array
    {
        $sources = [];

        foreach (SqlObjectKind::cases() as $kind) {
            foreach (new Filesystem()->files(\database_path($kind->value . 's')) as $file) {
                $source = $this->source($kind, $file->getPathname());
                $other = $sources[$source->name] ?? null;

                if ($other !== null) {
                    throw SqlObjectException::duplicateName($source->path(), $other->path());
                }

                $sources[$source->name] = $source;
            }
        }

        return $sources;
    }

    /**
     * @throws SqlObjectException
     */
    private function source(SqlObjectKind $kind, string $path): SqlObjectSource
    {
        $source = new SqlObjectSource($kind, \basename($path, '.sql'), (string) \file_get_contents($path));
        $pattern = '/^(?:' . \implode('|', self::SCHEMAS) . ')\.[a-z_][a-z0-9_]*\.sql$/';

        if (\preg_match($pattern, \basename($path)) !== 1) {
            throw SqlObjectException::misnamedFile($source->path());
        }

        return $source;
    }
}
