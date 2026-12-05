<?php

declare(strict_types=1);

namespace App\Application\Support;

final readonly class EmailAliasResolver
{
    /**
     * @param array<string, string> $aliases
     */
    public function __construct(
        private array $aliases,
    ) {}

    public function resolve(string $email): string
    {
        $normalized = \mb_strtolower(\mb_trim($email));

        foreach ($this->aliases as $from => $to) {
            if (\strcasecmp($from, $normalized) === 0) {
                return \mb_strtolower(\mb_trim($to));
            }
        }

        return $normalized;
    }
}
