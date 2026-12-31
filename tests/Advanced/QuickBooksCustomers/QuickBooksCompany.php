<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksCustomers;

/**
 * The names in one QuickBooks company. Each name has one holder, whatever its case. A clone keeps the company as it was.
 */
final class QuickBooksCompany
{
    private const int FIRST_ID = 501;

    /**
     * @var list<NameHolder>
     */
    private array $holders = [];

    /**
     * @param array<string, string> $details
     *
     * @return NameHolder|null null when the name is taken
     */
    public function add(string $displayName, HolderKind $kind, array $details = []): ?NameHolder
    {
        if ($this->holderOf($displayName) !== null) {
            return null;
        }

        $holder = new NameHolder((string) (self::FIRST_ID + \count($this->holders)), $displayName, $kind, $details);
        $this->holders[] = $holder;

        return $holder;
    }

    public function deactivate(string $displayName): void
    {
        $this->holders = \array_map(
            static fn(NameHolder $holder): NameHolder => $holder->kind->isCustomer() && $holder->has($displayName)
                ? $holder->made(HolderKind::InactiveCustomer)
                : $holder,
            $this->holders,
        );
    }

    public function holderOf(string $displayName): ?NameHolder
    {
        return \array_find($this->holders, static fn(NameHolder $holder): bool => $holder->has($displayName));
    }

    public function hasCustomer(string $displayName): bool
    {
        return $this->holderOf($displayName)?->kind->isCustomer() ?? false;
    }

    /**
     * @return list<NameHolder>
     */
    public function select(CustomerQuery $query): array
    {
        return \array_values(\array_filter($this->holders, $query->selects(...)));
    }
}
