<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksCustomers;

/**
 * A customer lookup as QuickBooks reads its text: a backslash in a quoted name stands before the character it escapes,
 * and inactive customers are found only when asked for.
 */
final readonly class CustomerQuery
{
    private const string NAME = "'(?:[^'\\\\]|\\\\.)*+'";

    /**
     * @param list<string> $names
     */
    private function __construct(
        private array $names,
        private bool $findsInactive,
    ) {}

    /**
     * @return self|null null when QuickBooks would refuse the text
     */
    public static function read(string $text): ?self
    {
        $pattern = '/^SELECT \* FROM Customer WHERE (?<inactive>Active IN \(true, false\) AND )?DisplayName IN '
            . '\((?<names>' . self::NAME . '(?:, ' . self::NAME . ')*+)\)(?: MAXRESULTS \d+)?$/Dsu';
        if (\preg_match($pattern, $text, $parts) !== 1) {
            return null;
        }

        \preg_match_all('/' . self::NAME . '/su', $parts['names'], $names);

        return new self(\array_map(self::unescaped(...), $names[0]), $parts['inactive'] !== '');
    }

    public function selects(NameHolder $holder): bool
    {
        return ($holder->kind === HolderKind::ActiveCustomer || ($this->findsInactive && $holder->kind->isCustomer()))
            && \array_any($this->names, $holder->has(...));
    }

    private static function unescaped(string $quoted): string
    {
        return (string) \preg_replace('/\\\\(.)/su', '$1', \mb_substr($quoted, 1, -1));
    }
}
