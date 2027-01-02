<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

use App\Application\Contracts\QuickBooks\OrderSyncQueryRepositoryInterface;
use App\Application\Contracts\QuickBooks\OrderSyncRepositoryInterface;
use App\Application\Contracts\QuickBooks\OrderSyncSourceQueryRepositoryInterface;
use App\Application\Enums\ClaimedWrite;
use App\Application\QuickBooks\OrderSync\DTOs\CatchUpCandidateWindowDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncClaimDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncClaimRulesDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncFailureDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncPostedDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncStateDTO;
use App\Application\QuickBooks\OrderSync\DTOs\SourceOrderRowDTO;
use App\Application\QuickBooks\OrderSync\DTOs\SourceOrderRowLineDTO;
use App\Application\QuickBooks\OrderSync\Enums\OrderSyncRowStatus;
use App\Domain\Catalog\Order\ValueObjects\OrderLifecycleStatus;
use App\Domain\Catalog\Order\ValueObjects\RawPaymentMethod;
use App\Domain\Shared\Pagination\ValueObjects\PageRequest;
use App\Domain\ValueObjects\PaginatedList;
use DateTimeImmutable;
use LogicException;
use Override;
use Tests\Unit\Application\QuickBooks\OrderSync\SyncOrderFixture;

/**
 * The orders and their sync rows as one worker finds them: each order as its fate says.
 */
final readonly class OrderTables implements OrderSyncQueryRepositoryInterface, OrderSyncRepositoryInterface, OrderSyncSourceQueryRepositoryInterface
{
    // intentional: far ahead of the real clock, which the claim service reads.
    private const string LEASE_END = '2100-01-04 09:00:00';

    /**
     * @param array<int, OrderFate> $fates      by order reference
     * @param list<int>             $candidates the references a range or a catch-up finds
     */
    public function __construct(
        private array $fates,
        private array $candidates,
    ) {}

    #[Override]
    public function findByReferences(array $references): array
    {
        $rows = [];
        foreach ($references as $reference) {
            $rows[$reference] = $this->row($reference);
        }

        return $rows;
    }

    #[Override]
    public function countPlacedIn(DateTimeImmutable $from, DateTimeImmutable $before): int
    {
        return \count($this->candidates);
    }

    #[Override]
    public function referencesPlacedIn(DateTimeImmutable $from, DateTimeImmutable $before): array
    {
        return $this->candidates;
    }

    #[Override]
    public function catchUpCandidates(CatchUpCandidateWindowDTO $window): array
    {
        return $this->candidates;
    }

    #[Override]
    public function statesFor(string $realmId, array $references): array
    {
        $states = [];
        foreach ($references as $reference) {
            $status = match ($this->fates[$reference] ?? null) {
                OrderFate::PostedBefore => OrderSyncRowStatus::Synced,
                OrderFate::InProgressElsewhere => OrderSyncRowStatus::Processing,
                default => null,
            };
            if ($status !== null) {
                $states[$reference] = new OrderSyncStateDTO($status, $status === OrderSyncRowStatus::Processing, null, null, null, null);
            }
        }

        return $states;
    }

    #[Override]
    public function claim(string $realmId, int $reference, int $orderExternalId, OrderSyncClaimRulesDTO $rules): OrderSyncClaimDTO
    {
        return new OrderSyncClaimDTO("row-{$reference}", 'claim-1', 1, new DateTimeImmutable(self::LEASE_END), null);
    }

    #[Override]
    public function recordSynced(string $orderSyncId, string $claimToken, OrderSyncPostedDTO $posted): ClaimedWrite
    {
        return ClaimedWrite::Written;
    }

    #[Override]
    public function recordFailed(string $orderSyncId, string $claimToken, OrderSyncFailureDTO $failure): ClaimedWrite
    {
        return ClaimedWrite::Written;
    }

    #[Override]
    public function release(string $orderSyncId, string $claimToken): ClaimedWrite
    {
        return ClaimedWrite::Written;
    }

    #[Override]
    public function paginateFailed(string $realmId, PageRequest $page): PaginatedList
    {
        throw new LogicException('Running a sync lists no failed orders');
    }

    private function row(int $reference): SourceOrderRowDTO
    {
        $fate = $this->fates[$reference] ?? OrderFate::Posts;

        return new SourceOrderRowDTO(
            reference: $reference,
            externalId: $reference + 50_000,
            createdAt: new DateTimeImmutable('2026-06-01 14:30:00'),
            status: $fate === OrderFate::Cancelled ? OrderLifecycleStatus::Cancelled : OrderLifecycleStatus::Processing,
            paymentMethod: RawPaymentMethod::OpayoHosted->value,
            billing: SyncOrderFixture::contact(),
            billingEmail: 'buyer@example.test',
            billingPhone: '01234 567890',
            delivery: SyncOrderFixture::contact(),
            shippingMethod: 'Next Day Delivery',
            shippingTotalNet: '0.000000',
            shippingVatRate: '20',
            comments: '',
            transactionId: '',
            lines: $fate === OrderFate::HasNoLines ? [] : [new SourceOrderRowLineDTO('SKU-1', 'Easy Grip Cutlery', 1, '8.333333', '1.666667', '20')],
        );
    }
}
