<?php

declare(strict_types=1);

namespace App\Application\Contracts\OrderRefund;

use App\Application\OrderRefund\DTOs\OriginalSaleDTO;
use App\Application\OrderRefund\DTOs\RefundReceiptDraftDTO;
use App\Application\OrderRefund\DTOs\RefundReceiptDTO;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Domain\QuickBooks\Exceptions\QuickBooksDeadlineExceededException;
use App\Domain\QuickBooks\Exceptions\QuickBooksFaultException;
use App\Domain\Shared\ValueObjects\Deadline;
use SensitiveParameter;

interface RefundReceiptClientInterface
{
    /**
     * @return RefundReceiptDTO|null null when QuickBooks has no refund receipt with the number
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws QuickBooksDeadlineExceededException
     * @throws QuickBooksFaultException
     * @throws UnexpectedApiResultException
     */
    public function findReceipt(#[SensitiveParameter] ApiKeyToken $accessToken, string $docNumber, Deadline $deadline): ?RefundReceiptDTO;

    /**
     * @return OriginalSaleDTO|null null when QuickBooks has no sales receipt with the number
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws QuickBooksDeadlineExceededException
     * @throws QuickBooksFaultException
     * @throws UnexpectedApiResultException
     */
    public function findSale(#[SensitiveParameter] ApiKeyToken $accessToken, string $docNumber, Deadline $deadline): ?OriginalSaleDTO;

    /**
     * @return RefundReceiptDTO the amounts QuickBooks worked out
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws QuickBooksDeadlineExceededException
     * @throws QuickBooksFaultException
     * @throws UnexpectedApiResultException
     */
    public function createReceipt(#[SensitiveParameter] ApiKeyToken $accessToken, RefundReceiptDraftDTO $draft, Deadline $deadline): RefundReceiptDTO;
}
