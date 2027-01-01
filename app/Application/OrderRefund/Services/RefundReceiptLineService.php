<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\Services;

use App\Application\Contracts\OrderRefund\LinnworksRefundClientInterface;
use App\Application\Contracts\OrderRefund\RefundOrderQueryRepositoryInterface;
use App\Application\Contracts\QuickBooks\QuickBooksMappingRepositoryInterface;
use App\Application\Contracts\QuickBooks\QuickBooksOrderPostingInterface;
use App\Application\Contracts\QuickBooks\QuickBooksRealmInterface;
use App\Application\OrderRefund\DTOs\LinnworksRefundLineDTO;
use App\Application\OrderRefund\DTOs\OriginalSaleDTO;
use App\Application\OrderRefund\DTOs\RefundReceiptLineDTO;
use App\Application\OrderRefund\DTOs\StaffRefundDTO;
use App\Application\OrderRefund\Transformers\RefundReceiptLineTransformer;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\AbstractDomainException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\Shared\ValueObjects\Deadline;
use SensitiveParameter;

final readonly class RefundReceiptLineService
{
    public function __construct(
        private LinnworksRefundClientInterface $linnworks,
        private RefundOrderQueryRepositoryInterface $orders,
        private QuickBooksOrderPostingInterface $quickBooks,
        private QuickBooksMappingRepositoryInterface $mappings,
        private QuickBooksRealmInterface $realm,
    ) {}

    /**
     * @return list<RefundReceiptLineDTO>
     *
     * @throws AbstractDomainException
     * @throws DatabaseExceptionInterface
     */
    public function build(#[SensitiveParameter] ApiKeyToken $token, StaffRefundDTO $refund, OriginalSaleDTO $sale, Deadline $deadline): array
    {
        $booked = $this->linnworks->find($refund->tag->linnworksRefundId)
            ?? throw new ValidationFailedException('Linnworks no longer has this refund.');
        $lines = \array_values(\array_filter($booked->lines, static fn(LinnworksRefundLineDTO $line): bool => ! $line->amount->isZero()));
        $rates = $this->orders->rates($refund->linnworksOrderId);

        $skus = \array_map(static fn(LinnworksRefundLineDTO $line): ?Sku => $line->isShipping ? null : $rates->item($line->orderItemId)?->sku, $lines);
        $transformer = new RefundReceiptLineTransformer(
            $rates,
            $this->quickBooks->findItems($token, \array_values(\array_filter($skus, static fn(?Sku $sku): bool => $sku !== null)), $deadline),
            $sale,
            $this->mappings->resolvedRefs($this->realm->realmId()),
        );

        return \array_map($transformer->transform(...), $lines);
    }
}
