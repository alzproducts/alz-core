<?php

declare(strict_types=1);

namespace App\Infrastructure\QuickBooks\Mappers;

use App\Application\OrderRefund\DTOs\RefundReceiptDraftDTO;
use App\Application\OrderRefund\DTOs\RefundReceiptLineDTO;
use LogicException;
use QuickBooksOnline\API\Data\IPPRefundReceipt;
use QuickBooksOnline\API\Facades\RefundReceipt;

/**
 * Amounts are tax-inclusive: from a rounded net QBO can work out a VAT that is a penny away from what was refunded.
 */
final readonly class QuickBooksRefundReceiptMapper
{
    private const string SALES_ITEM_LINE = 'SalesItemLineDetail';

    public static function toEntity(RefundReceiptDraftDTO $draft): IPPRefundReceipt
    {
        $receipt = RefundReceipt::create(self::payload($draft));

        if (!$receipt instanceof IPPRefundReceipt) {
            throw new LogicException('The SDK facade did not build a refund receipt');
        }

        return $receipt;
    }

    /**
     * @return array<string, mixed>
     */
    private static function payload(RefundReceiptDraftDTO $draft): array
    {
        $sale = $draft->sale;

        return QuickBooksDocumentPayload::present([
            'DocNumber' => $draft->docNumber,
            'TxnDate' => $draft->txnDate->format('Y-m-d'),
            'CustomerRef' => QuickBooksDocumentPayload::ref($sale->customerId),
            'PaymentMethodRef' => self::ref($sale->paymentMethodId),
            'DepositToAccountRef' => self::ref($sale->depositAccountId),
            'DepartmentRef' => self::ref($sale->departmentId),
            'GlobalTaxCalculation' => 'TaxInclusive',
            'Line' => \array_map(self::line(...), $draft->lines),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function line(RefundReceiptLineDTO $line): array
    {
        $net = $line->gross->less($line->vat)->toDecimal();
        $detail = [
            'ItemRef' => QuickBooksDocumentPayload::ref($line->itemId ?? QuickBooksDocumentPayload::SHIPPING_ITEM_ID),
            'TaxCodeRef' => QuickBooksDocumentPayload::ref($line->taxCodeId),
            'TaxInclusiveAmt' => $line->gross->toDecimal(),
        ];

        return [
            'Amount' => $net,
            'Description' => $line->description,
            'DetailType' => self::SALES_ITEM_LINE,
            self::SALES_ITEM_LINE => $line->itemId === null ? $detail : [...$detail, 'UnitPrice' => $net, 'Qty' => 1],
        ];
    }

    /**
     * @return array{value: string}|null
     */
    private static function ref(?string $id): ?array
    {
        return $id === null ? null : QuickBooksDocumentPayload::ref($id);
    }
}
