<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksCustomers;

use App\Application\QuickBooks\OrderSync\DTOs\CustomerDraftDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderContactDTO;
use App\Application\QuickBooks\OrderSync\DTOs\StructuredAddressDTO;

final class CodedDraft
{
    /** The customer fields an order fills, as QuickBooks names them. */
    public const array FIELDS = [
        'GivenName',
        'FamilyName',
        'CompanyName',
        'PrimaryEmailAddr/Address',
        'PrimaryPhone/FreeFormNumber',
        'BillAddr/Line1',
        'BillAddr/Line2',
        'BillAddr/City',
        'BillAddr/PostalCode',
        'BillAddr/Country',
    ];

    /**
     * @param array<string, string> $details by field name; a field left out is blank
     */
    public static function of(string $displayName, array $details = []): CustomerDraftDTO
    {
        return new CustomerDraftDTO(
            displayName: $displayName,
            givenName: $details['GivenName'] ?? '',
            familyName: $details['FamilyName'] ?? '',
            companyName: $details['CompanyName'] ?? '',
            email: $details['PrimaryEmailAddr/Address'] ?? '',
            phone: $details['PrimaryPhone/FreeFormNumber'] ?? '',
            billingAddress: StructuredAddressDTO::fromContact(new OrderContactDTO(
                name: '',
                company: '',
                line1: $details['BillAddr/Line1'] ?? '',
                line2: $details['BillAddr/Line2'] ?? '',
                line3: '',
                city: $details['BillAddr/City'] ?? '',
                postcode: $details['BillAddr/PostalCode'] ?? '',
                country: $details['BillAddr/Country'] ?? '',
            )),
        );
    }

    /**
     * @param list<int> $codes one per field: 0 leaves it blank
     *
     * @return array<string, string> the fields that are not blank
     */
    public static function details(array $codes): array
    {
        $details = [];
        foreach (self::FIELDS as $index => $field) {
            $code = $codes[$index] ?? 0;
            if ($code > 0) {
                $details[$field] = CodedText::of($code - 1);
            }
        }

        return $details;
    }
}
