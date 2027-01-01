<?php

declare(strict_types=1);

namespace App\Infrastructure\QuickBooks;

enum QuickBooksCall: string
{
    private const int ORDER_CHUNK_TIMEOUT_SECONDS = 60;

    private const int DEFAULT_TIMEOUT_SECONDS = 15;

    case DocumentLookup = 'document_lookup';
    case ItemLookup = 'item_lookup';
    case CustomerLookup = 'customer_lookup';
    case CustomerCreate = 'customer_create';
    case BatchCreate = 'batch_create';
    case CompanyInfo = 'company_info';
    case MappingCandidates = 'mapping_candidates';
    case RefundReceiptLookup = 'refund_receipt_lookup';
    case RefundReceiptCreate = 'refund_receipt_create';
    case Other = 'other';

    public function timeoutSeconds(): int
    {
        return match ($this) {
            self::DocumentLookup, self::ItemLookup, self::CustomerLookup, self::CustomerCreate, self::BatchCreate => self::ORDER_CHUNK_TIMEOUT_SECONDS,
            self::CompanyInfo, self::MappingCandidates, self::RefundReceiptLookup, self::RefundReceiptCreate, self::Other => self::DEFAULT_TIMEOUT_SECONDS,
        };
    }
}
