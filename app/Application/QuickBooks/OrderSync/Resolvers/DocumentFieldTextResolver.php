<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\Resolvers;

use App\Application\QuickBooks\OrderSync\DTOs\OrderContactDTO;

final class DocumentFieldTextResolver
{
    private const int SHIP_VIA_MAX_LENGTH = 31;

    public static function referenceNumber(string $orderReference): string
    {
        return 'A' . $orderReference;
    }

    public static function removeFirstColonAndFirstSemicolon(string $value): string
    {
        // intentional: Zap parity; the Zap's single string replace drops only the first of each.
        return self::removeFirst(self::removeFirst($value, ':'), ';');
    }

    public static function poNumber(string $comments): string
    {
        $upper = \mb_strtoupper($comments);

        if ($comments === '' || \str_contains($comments, '*>') || ! \str_contains($upper, 'REFERENCE')) {
            return '';
        }

        return self::removeFirst(\explode('REFERENCE', $upper)[1], ' ');
    }

    public static function shipVia(string $shippingMethod): string
    {
        $cleaned = self::removeFirstColonAndFirstSemicolon($shippingMethod);
        $parenthesis = \mb_strpos($cleaned, '(');
        $method = $parenthesis === false ? $cleaned : \mb_substr($cleaned, 0, $parenthesis);

        return \mb_substr(\mb_trim($method), 0, self::SHIP_VIA_MAX_LENGTH);
    }

    public static function transactionId(string $transactionId): string
    {
        return \str_contains($transactionId, '{') ? '' : $transactionId;
    }

    /**
     * @param array{string, string} $heading
     */
    public static function addressText(array $heading, OrderContactDTO $contact): string
    {
        return \implode("\n", [
            ...$heading,
            $contact->line1,
            $contact->line2,
            $contact->line3,
            $contact->city . ', ' . $contact->postcode,
            $contact->country,
        ]);
    }

    private static function removeFirst(string $value, string $needle): string
    {
        $position = \mb_strpos($value, $needle);

        return $position === false
            ? $value
            : \mb_substr($value, 0, $position) . \mb_substr($value, $position + \mb_strlen($needle));
    }
}
