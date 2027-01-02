<?php

declare(strict_types=1);

namespace App\Infrastructure\QuickBooks;

use QuickBooksOnline\API\Data\IPPReferenceType;
use QuickBooksOnline\API\Data\IPPSalesReceipt;

/**
 * Takes mixed values: the SDK's PHPDoc types are not what its XML parse leaves.
 */
final class QuickBooksSaleLineReader
{
    /**
     * @return array<array-key, non-empty-string> the tax code ID of each line by its item ID
     */
    public static function taxCodeIds(IPPSalesReceipt $sale): array
    {
        $lines = self::field($sale, 'Line');
        $taxCodeIds = [];
        foreach (\is_array($lines) ? $lines : [$lines] as $line) {
            $detail = self::field($line, 'SalesItemLineDetail');
            $itemId = self::text(self::field($detail, 'ItemRef'));
            $taxCodeId = self::text(self::field($detail, 'TaxCodeRef'));
            if ($itemId !== null && $taxCodeId !== null) {
                $taxCodeIds[$itemId] = $taxCodeId;
            }
        }

        return $taxCodeIds;
    }

    public static function field(mixed $value, string $field): mixed
    {
        return \is_object($value) ? \get_object_vars($value)[$field] ?? null : null;
    }

    /**
     * @return non-empty-string|null
     */
    public static function text(mixed $value): ?string
    {
        $plain = $value instanceof IPPReferenceType ? $value->value : $value;
        $text = \is_scalar($plain) ? \mb_trim((string) $plain) : '';

        return $text === '' ? null : $text;
    }
}
