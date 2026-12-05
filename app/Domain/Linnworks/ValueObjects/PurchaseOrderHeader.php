<?php

declare(strict_types=1);

namespace App\Domain\Linnworks\ValueObjects;

use App\Domain\Linnworks\Enums\PurchaseOrderStatus;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\Guid;
use App\Domain\ValueObjects\TaxRate;
use DateTimeImmutable;

final readonly class PurchaseOrderHeader
{
    public function __construct(
        public Guid $pkPurchaseId,
        public Guid $fkSupplierId,
        public Guid $fkLocationId,
        public string $externalInvoiceNumber,
        public PurchaseOrderStatus $status,
        public bool $locked,
        public int $lineCount,
        public int $deliveredLinesCount,
        public string $currency,
        public string $supplierReferenceNumber,
        public int $unitAmountTaxIncludedType,
        public Money $postagePaid,
        public float $totalCost,
        public float $taxPaid,
        public ?TaxRate $shippingTaxRate,
        public float $conversionRate,
        public float $convertedShippingCost,
        public float $convertedShippingTax,
        public float $convertedOtherCost,
        public float $convertedOtherTax,
        public float $convertedGrandTotal,
        public ?DateTimeImmutable $dateOfPurchase = null,
        public ?DateTimeImmutable $dateOfDelivery = null,
        public ?DateTimeImmutable $quotedDeliveryDate = null,
    ) {}
}
