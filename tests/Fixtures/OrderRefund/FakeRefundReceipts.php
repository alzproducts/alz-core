<?php

declare(strict_types=1);

namespace Tests\Fixtures\OrderRefund;

use App\Application\Contracts\OrderRefund\RefundReceiptClientInterface;
use App\Application\OrderRefund\DTOs\OriginalSaleDTO;
use App\Application\OrderRefund\DTOs\RefundReceiptDraftDTO;
use App\Application\OrderRefund\DTOs\RefundReceiptDTO;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Shared\ValueObjects\Deadline;
use Override;
use SensitiveParameter;

final class FakeRefundReceipts implements RefundReceiptClientInterface
{
    public ?OriginalSaleDTO $sale = null;

    public int $lookups = 0;

    /** @var array<string, RefundReceiptDTO> by document number */
    public array $receipts = [];

    /** @var list<RefundReceiptDraftDTO> */
    public array $created = [];

    public ?RefundReceiptDTO $answer = null;

    #[Override]
    public function findReceipt(#[SensitiveParameter] ApiKeyToken $accessToken, string $docNumber, Deadline $deadline): ?RefundReceiptDTO
    {
        ++$this->lookups;

        return $this->receipts[$docNumber] ?? null;
    }

    #[Override]
    public function findSale(#[SensitiveParameter] ApiKeyToken $accessToken, string $docNumber, Deadline $deadline): ?OriginalSaleDTO
    {
        return $this->sale;
    }

    #[Override]
    public function createReceipt(#[SensitiveParameter] ApiKeyToken $accessToken, RefundReceiptDraftDTO $draft, Deadline $deadline): RefundReceiptDTO
    {
        $this->created[] = $draft;

        return $this->receipts[$draft->docNumber] = $this->answer ?? new RefundReceiptDTO($draft->total(), $draft->vat());
    }
}
