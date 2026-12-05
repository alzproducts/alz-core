<?php

declare(strict_types=1);

namespace App\Infrastructure\Support;

final class CsvFormatter
{
    /**
     * @param array<string> $headers Column header names
     * @param array<int, array<string>> $rows Data rows (each row is array of string values matching header order)
     *
     * @return string CSV content with CRLF line endings
     */
    public static function format(array $headers, array $rows): string
    {
        $lines = [];

        $headerLine = \implode(',', \array_map(self::escapeValue(...), $headers));
        $lines[] = $headerLine;

        foreach ($rows as $row) {
            $rowLine = \implode(',', \array_map(self::escapeValue(...), $row));
            $lines[] = $rowLine;
        }

        return \implode("\r\n", $lines) . "\r\n";
    }

    public static function escapeValue(string $value): string
    {
        if (\str_contains($value, ',') || \str_contains($value, '"') || \str_contains($value, "\n")) {
            $value = \str_replace('"', '""', $value);

            return "\"{$value}\"";
        }

        return $value;
    }
}
