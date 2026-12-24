<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksCustomers;

final readonly class NameHolder
{
    /**
     * @param array<string, string> $details by QuickBooks field name, such as `BillAddr/Line1`
     */
    public function __construct(
        public string $id,
        public string $displayName,
        public HolderKind $kind,
        public array $details = [],
    ) {}

    public function has(string $displayName): bool
    {
        return self::folded($this->displayName) === self::folded($displayName);
    }

    public function made(HolderKind $kind): self
    {
        return new self($this->id, $this->displayName, $kind, $this->details);
    }

    public static function folded(string $displayName): string
    {
        return \mb_convert_case($displayName, MB_CASE_FOLD_SIMPLE);
    }
}
