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
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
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

    /** Under the step's four-hour retry window, so the reason listed is the missing sale. */
    private const int WAIT_FOR_SALE_SECONDS = 10800;

    private const int LOOK_FOR_SALE_AGAIN_SECONDS = 1800;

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
            $draft = $this->draft($token, $refund, $deadline, $now);
            self::assertMatches($draft, $this->receipts->createReceipt($token, $draft, $deadline));

            return;
        }

        $this->checkExisting($token, $refund, $existing, $now);
    }

    /**
     * @throws AbstractDomainException
     * @throws DatabaseExceptionInterface
     */
    private function checkExisting(#[SensitiveParameter] ApiKeyToken $token, StaffRefundDTO $refund, RefundReceiptDTO $existing, DateTimeImmutable $now): void
    {
        if ($existing->total->pence !== $refund->amount->pence) {
            throw new ValidationFailedException("QuickBooks already has refund receipt {$this->docNumber($refund->tag->linnworksRefundId)} for another amount (£{$existing->total->toDecimal()}).");
        }

        try {
            $draft = $this->draft($token, $refund, Deadline::after($now, self::DEADLINE_SECONDS), $now);
        } catch (ValidationFailedException) {
            // intentional: staff make the receipt by hand when its lines cannot be worked out, so only its total is checked.
            return;
        }
        self::assertMatches($draft, $existing);
    }

    /**
     * @throws AbstractDomainException
     * @throws DatabaseExceptionInterface
     */
    private function draft(#[SensitiveParameter] ApiKeyToken $token, StaffRefundDTO $refund, Deadline $deadline, DateTimeImmutable $now): RefundReceiptDraftDTO
    {
        $saleNumber = $this->docNumber($refund->order->reference);
        $sale = $this->receipts->findSale($token, $saleNumber, $deadline) ?? throw self::noSale($saleNumber, $refund, $now);

        $draft = new RefundReceiptDraftDTO(
            docNumber: $this->docNumber($refund->tag->linnworksRefundId),
            txnDate: OrderSyncCalendarResolver::documentDate($now),
            sale: $sale,
            lines: $this->lines->build($token, $refund, $sale, $deadline),
        );
        if ($draft->total()->pence !== $refund->amount->pence) {
            throw new ValidationFailedException('The refund lines in Linnworks do not add up to the amount refunded.');
        }

        return $draft;
    }

    /**
     * The hourly order sync can still be about to post a recent order's sale.
     */
    private static function noSale(string $saleNumber, StaffRefundDTO $refund, DateTimeImmutable $now): ExternalServiceUnavailableException|ValidationFailedException
    {
        return $now->getTimestamp() - $refund->queuedAt->getTimestamp() < self::WAIT_FOR_SALE_SECONDS
            ? new ExternalServiceUnavailableException('QuickBooks', self::LOOK_FOR_SALE_AGAIN_SECONDS)
            : new ValidationFailedException("QuickBooks has no sales receipt {$saleNumber} to refund.");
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
        // intentional: QuickBooks may round the VAT of lines that share a rate together, a penny or less from ours for each further line.
        $roundingPence = \max(0, \count($draft->lines) - 1);
        $vatMatches = \abs($created->vat->pence - $draft->vat()->pence) <= $roundingPence;
        if ($vatMatches && $created->total->pence === $draft->total()->pence) {
            return;
        }

        // intentional: a permanent failure, as only staff can correct the receipt.
        throw new UnexpectedApiResultException('QuickBooks', \sprintf(
            'It has refund receipt %s with total £%s and VAT £%s, not £%s and £%s. Correct it there, then retry.',
            $draft->docNumber,
            $created->total->toDecimal(),
            $created->vat->toDecimal(),
            $draft->total()->toDecimal(),
            $draft->vat()->toDecimal(),
        ));
    }
}
