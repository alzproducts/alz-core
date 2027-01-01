<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\Services;

use App\Application\Contracts\OrderRefund\RefundReceiptClientInterface;
use App\Application\Contracts\QuickBooks\OrderSyncSettingsInterface;
use App\Application\OrderRefund\DTOs\RefundReceiptDraftDTO;
use App\Application\OrderRefund\DTOs\RefundReceiptDTO;
use App\Application\OrderRefund\DTOs\StaffRefundDTO;
use App\Application\QuickBooks\OrderSync\Resolvers\OrderSyncCalendarResolver;
use App\Application\QuickBooks\Services\QuickBooksTokenService;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\AbstractDomainException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\Shared\ValueObjects\Deadline;
use DateTimeImmutable;
use SensitiveParameter;

final readonly class RefundReceiptStepService
{
    private const int DEADLINE_SECONDS = 60;

    public function __construct(
        private QuickBooksTokenService $tokens,
        private RefundReceiptClientInterface $receipts,
        private RefundReceiptLineService $lines,
        private OrderSyncSettingsInterface $settings,
    ) {}

    /**
     * @throws AbstractDomainException
     * @throws DatabaseExceptionInterface
     */
    public function run(StaffRefundDTO $refund, DateTimeImmutable $now): void
    {
        $token = $this->tokens->accessToken();
        $deadline = Deadline::after($now, self::DEADLINE_SECONDS);
        $docNumber = $this->docNumber($refund->tag->linnworksRefundId);

        $existing = $this->receipts->findReceipt($token, $docNumber, $deadline);
        if ($existing === null) {
            $this->create($token, $refund, $deadline, $now);

            return;
        }

        if ($existing->total->pence !== $refund->amount->pence) {
            throw new ValidationFailedException("QuickBooks already has refund receipt {$docNumber} for another amount (£{$existing->total->toDecimal()}).");
        }
    }

    /**
     * @throws AbstractDomainException
     * @throws DatabaseExceptionInterface
     */
    private function create(#[SensitiveParameter] ApiKeyToken $token, StaffRefundDTO $refund, Deadline $deadline, DateTimeImmutable $now): void
    {
        $saleNumber = $this->docNumber($refund->order->reference);
        $sale = $this->receipts->findSale($token, $saleNumber, $deadline)
            ?? throw new ValidationFailedException("QuickBooks has no sales receipt {$saleNumber} to refund.");

        $draft = new RefundReceiptDraftDTO(
            docNumber: $this->docNumber($refund->tag->linnworksRefundId),
            txnDate: OrderSyncCalendarResolver::documentDate($now),
            sale: $sale,
            lines: $this->lines->build($token, $refund, $sale, $deadline),
        );
        if ($draft->total()->pence !== $refund->amount->pence) {
            throw new ValidationFailedException('The refund lines in Linnworks no longer add up to the amount refunded.');
        }

        self::assertMatches($draft, $this->receipts->createReceipt($token, $draft, $deadline));
    }

    /**
     * @throws InvalidConfigurationException
     */
    private function docNumber(int $number): string
    {
        return $this->settings->runLabels()->docNumberPrefix . $number;
    }

    /**
     * @throws UnexpectedApiResultException
     */
    private static function assertMatches(RefundReceiptDraftDTO $draft, RefundReceiptDTO $created): void
    {
        if ($created->total->pence === $draft->total()->pence && $created->vat->pence === $draft->vat()->pence) {
            return;
        }

        // intentional: a permanent failure, as an automatic retry would find the receipt and take it as right.
        throw new UnexpectedApiResultException('QuickBooks', \sprintf(
            'It made refund receipt %s with total £%s and VAT £%s, not £%s and £%s. Correct it there, then retry.',
            $draft->docNumber,
            $created->total->toDecimal(),
            $created->vat->toDecimal(),
            $draft->total()->toDecimal(),
            $draft->vat()->toDecimal(),
        ));
    }
}
