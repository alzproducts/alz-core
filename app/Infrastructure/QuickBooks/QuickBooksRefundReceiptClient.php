<?php

declare(strict_types=1);

namespace App\Infrastructure\QuickBooks;

use App\Application\Contracts\OrderRefund\RefundReceiptClientInterface;
use App\Application\OrderRefund\DTOs\OriginalSaleDTO;
use App\Application\OrderRefund\DTOs\RefundReceiptDraftDTO;
use App\Application\OrderRefund\DTOs\RefundReceiptDTO;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Domain\OrderRefund\ValueObjects\PenceAmount;
use App\Domain\QuickBooks\Exceptions\QuickBooksDeadlineExceededException;
use App\Domain\QuickBooks\Exceptions\QuickBooksFaultException;
use App\Domain\Shared\ValueObjects\Deadline;
use App\Infrastructure\QuickBooks\Mappers\QuickBooksDocumentPayload;
use App\Infrastructure\QuickBooks\Mappers\QuickBooksRefundReceiptMapper;
use Override;
use Psr\Log\LoggerInterface;
use QuickBooksOnline\API\Data\IPPRefundReceipt;
use QuickBooksOnline\API\Data\IPPSalesReceipt;
use SensitiveParameter;

final readonly class QuickBooksRefundReceiptClient implements RefundReceiptClientInterface
{
    public function __construct(
        private QuickBooksTransport $transport,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws QuickBooksDeadlineExceededException
     * @throws QuickBooksFaultException
     * @throws UnexpectedApiResultException
     */
    #[Override]
    public function findReceipt(#[SensitiveParameter] ApiKeyToken $accessToken, string $docNumber, Deadline $deadline): ?RefundReceiptDTO
    {
        $receipt = $this->findOne($accessToken, 'RefundReceipt', $docNumber, $deadline);

        return $receipt === null ? null : $this->amounts($receipt);
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws QuickBooksDeadlineExceededException
     * @throws QuickBooksFaultException
     * @throws UnexpectedApiResultException
     */
    #[Override]
    public function findSale(#[SensitiveParameter] ApiKeyToken $accessToken, string $docNumber, Deadline $deadline): ?OriginalSaleDTO
    {
        $sale = $this->findOne($accessToken, 'SalesReceipt', $docNumber, $deadline);
        if ($sale === null) {
            return null;
        }
        if (!$sale instanceof IPPSalesReceipt) {
            throw $this->unexpected('Sales receipt query returned another entity');
        }

        $taxCodeIds = QuickBooksSaleLineReader::taxCodeIds($sale);

        return new OriginalSaleDTO(
            customerId: QuickBooksSaleLineReader::text($sale->CustomerRef) ?? throw $this->unexpected('Sales receipt has no customer'),
            paymentMethodId: QuickBooksSaleLineReader::text($sale->PaymentMethodRef),
            depositAccountId: QuickBooksSaleLineReader::text($sale->DepositToAccountRef),
            departmentId: QuickBooksSaleLineReader::text($sale->DepartmentRef),
            deliveryCountry: QuickBooksSaleLineReader::text(QuickBooksSaleLineReader::field($sale->ShipAddr, 'Country')) ?? '',
            shippingTaxCodeId: $taxCodeIds[QuickBooksDocumentPayload::SHIPPING_ITEM_ID] ?? null,
            taxCodeIds: $taxCodeIds,
        );
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws QuickBooksDeadlineExceededException
     * @throws QuickBooksFaultException
     * @throws UnexpectedApiResultException
     */
    #[Override]
    public function createReceipt(#[SensitiveParameter] ApiKeyToken $accessToken, RefundReceiptDraftDTO $draft, Deadline $deadline): RefundReceiptDTO
    {
        return $this->amounts($this->transport->add(
            $accessToken,
            QuickBooksRefundReceiptMapper::toEntity($draft),
            IPPRefundReceipt::class,
            new QuickBooksCallSpec(QuickBooksCall::RefundReceiptCreate, $deadline),
        ));
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws QuickBooksDeadlineExceededException
     * @throws QuickBooksFaultException
     * @throws UnexpectedApiResultException
     */
    private function findOne(#[SensitiveParameter] ApiKeyToken $accessToken, string $entity, string $docNumber, Deadline $deadline): ?object
    {
        $query = "SELECT * FROM {$entity} WHERE DocNumber IN " . QuickBooksQueryEscaper::inList([$docNumber]);
        $rows = $this->transport->query($accessToken, $query, new QuickBooksCallSpec(QuickBooksCall::RefundReceiptLookup, $deadline));

        if (\count($rows) > 1) {
            throw $this->unexpected("More than one {$entity} has the number {$docNumber}");
        }

        return $rows[0] ?? null;
    }

    /**
     * @throws UnexpectedApiResultException
     */
    private function amounts(object $receipt): RefundReceiptDTO
    {
        if (!$receipt instanceof IPPRefundReceipt) {
            throw $this->unexpected('Refund receipt query returned another entity');
        }

        $total = QuickBooksSaleLineReader::text($receipt->TotalAmt);
        $vat = QuickBooksSaleLineReader::text(QuickBooksSaleLineReader::field($receipt->TxnTaxDetail, 'TotalTax')) ?? '0';
        if ($total === null || !\is_numeric($total) || !\is_numeric($vat)) {
            throw $this->unexpected('Refund receipt has no usable total');
        }

        return new RefundReceiptDTO(PenceAmount::fromPounds((float) $total), PenceAmount::fromPounds((float) $vat));
    }

    private function unexpected(string $reason): UnexpectedApiResultException
    {
        $this->logger->error('QuickBooks API returned an unexpected result', ['reason' => $reason]);

        return new UnexpectedApiResultException(QuickBooksOAuthHttpTransport::SERVICE_NAME, $reason);
    }
}
