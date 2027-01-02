<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

use App\Application\Contracts\QuickBooks\QuickBooksOrderPostingInterface;
use App\Application\QuickBooks\OrderSync\DTOs\CustomerDraftDTO;
use App\Application\QuickBooks\OrderSync\DTOs\CustomerMatchDTO;
use App\Application\QuickBooks\OrderSync\DTOs\CustomerResolutionDTO;
use App\Application\QuickBooks\OrderSync\DTOs\PostableDocumentDTO;
use App\Application\QuickBooks\OrderSync\Results\BatchItemOutcomeResult;
use App\Application\QuickBooks\OrderSync\Results\CustomerResolutionResult;
use App\Application\QuickBooks\OrderSync\Results\DocumentLookupResult;
use App\Application\QuickBooks\OrderSync\Results\ItemLookupResult;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\QuickBooks\Exceptions\QuickBooksDeadlineExceededException;
use App\Domain\Shared\ValueObjects\Deadline;
use Override;
use SensitiveParameter;

/**
 * QuickBooks as one chunk meets it: its first call fails, or it takes every document.
 */
final readonly class ChunkQuickBooks implements QuickBooksOrderPostingInterface
{
    public function __construct(private ChunkFate $fate) {}

    #[Override]
    public function findDocuments(#[SensitiveParameter] ApiKeyToken $accessToken, array $docNumbers, Deadline $deadline): DocumentLookupResult
    {
        return match ($this->fate) {
            ChunkFate::QuickBooksIsDown => throw new ExternalServiceUnavailableException('QuickBooks'),
            ChunkFate::RunsOutOfTime => throw new QuickBooksDeadlineExceededException(0.0),
            ChunkFate::ReachesQuickBooks,
            ChunkFate::TokenServiceIsDown,
            ChunkFate::TokenIsRejected,
            ChunkFate::NoFreeSlot => new DocumentLookupResult([]),
        };
    }

    #[Override]
    public function findItems(#[SensitiveParameter] ApiKeyToken $accessToken, array $skus, Deadline $deadline): ItemLookupResult
    {
        return ItemLookupResult::fromMatches(
            $skus,
            \array_map(static fn(Sku $sku): array => ['name' => $sku->value, 'id' => "item-{$sku->value}"], $skus),
        );
    }

    #[Override]
    public function findOrCreateCustomers(#[SensitiveParameter] ApiKeyToken $accessToken, array $customers, Deadline $deadline): CustomerResolutionResult
    {
        return CustomerResolutionResult::of(\array_map(
            static fn(CustomerDraftDTO $customer): CustomerResolutionDTO => CustomerResolutionDTO::matched(
                $customer->displayName,
                new CustomerMatchDTO('customer-1', $customer->displayName, null, 'GBP'),
            ),
            $customers,
        ));
    }

    #[Override]
    public function createDocuments(#[SensitiveParameter] ApiKeyToken $accessToken, array $documents, Deadline $deadline): array
    {
        return \array_map(
            static fn(PostableDocumentDTO $document): BatchItemOutcomeResult => BatchItemOutcomeResult::created("qbo-{$document->draft->core->docNumber}"),
            $documents,
        );
    }
}
