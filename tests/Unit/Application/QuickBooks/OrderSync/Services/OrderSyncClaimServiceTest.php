<?php

declare(strict_types=1);

namespace Tests\Unit\Application\QuickBooks\OrderSync\Services;

use App\Application\Contracts\QuickBooks\OrderSyncQueryRepositoryInterface;
use App\Application\Contracts\QuickBooks\OrderSyncRepositoryInterface;
use App\Application\Contracts\QuickBooks\OrderSyncSourceQueryRepositoryInterface;
use App\Application\QuickBooks\OrderSync\DTOs\ClaimedOrderDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderChunkRunDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncChunkDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncClaimDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncClaimRulesDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncResultDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncStateDTO;
use App\Application\QuickBooks\OrderSync\DTOs\SourceOrderRowDTO;
use App\Application\QuickBooks\OrderSync\Enums\OrderSyncRowStatus;
use App\Application\QuickBooks\OrderSync\Enums\OrderSyncTrigger;
use App\Application\QuickBooks\OrderSync\Enums\SyncOutcome;
use App\Application\QuickBooks\OrderSync\Enums\SyncReasonCode;
use App\Application\QuickBooks\OrderSync\Results\OrderClaimResult;
use App\Application\QuickBooks\OrderSync\Services\OrderSyncClaimService;
use App\Application\QuickBooks\OrderSync\Services\OrderSyncRecoveryService;
use App\Domain\Catalog\Order\ValueObjects\OrderLifecycleStatus;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\QuickBooks\OrderSync\Enums\DocType;
use App\Domain\Shared\ValueObjects\Deadline;
use DateTimeImmutable;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Application\QuickBooks\OrderSync\SyncOrderFixture;

#[CoversClass(OrderSyncClaimService::class)]
#[CoversClass(OrderClaimResult::class)]
#[Group('bypass-finals')]
final class OrderSyncClaimServiceTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private const string REALM = '9130000000000001';

    private const string RUN_ID = '0f8b6d2e-3c1a-4e5b-9a7d-2b6c4e8f1a90';

    private MockInterface&OrderSyncSourceQueryRepositoryInterface $sourceOrders;

    private MockInterface&OrderSyncQueryRepositoryInterface $states;

    private MockInterface&OrderSyncRepositoryInterface $orderSyncs;

    private MockInterface&OrderSyncRecoveryService $recovery;

    private Deadline $openDeadline;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->sourceOrders = Mockery::mock(OrderSyncSourceQueryRepositoryInterface::class);
        $this->states = Mockery::mock(OrderSyncQueryRepositoryInterface::class);
        $this->orderSyncs = Mockery::mock(OrderSyncRepositoryInterface::class);
        $this->recovery = Mockery::mock(OrderSyncRecoveryService::class);
        $this->openDeadline = Deadline::after(new DateTimeImmutable(), 3600);
    }

    #[Test]
    public function claims_a_claimable_order_with_the_run_rules(): void
    {
        $this->givenSource([1 => self::row(1)], []);
        $this->orderSyncs->expects('claim')
            ->with(self::REALM, 1, 5001, Mockery::on(static fn(OrderSyncClaimRulesDTO $rules): bool => ! $rules->forceRetry
                && ! $rules->refuseUnknownOutcome
                && ! $rules->retryItemMissing))
            ->andReturn(self::claim(1));

        $result = $this->service()->claim(self::chunkRun([1]), $this->openDeadline);

        $this->assertSame([], $result->refused);
        $this->assertCount(1, $result->claimed);
        $this->assertSame(1, $result->claimed[0]->row->reference);
        $this->assertSame('token-1', $result->claimed[0]->claim->claimToken);
        $this->assertFalse($result->claimed[0]->lastAttempt);
    }

    #[Test]
    public function marks_a_claim_on_the_final_attempt_as_the_last_attempt(): void
    {
        $this->givenSource([1 => self::row(1)], []);
        $this->orderSyncs->expects('claim')->andReturn(self::claim(1));

        $result = $this->service()->claim(self::chunkRun([1], attempt: OrderChunkRunDTO::MAX_ATTEMPTS), $this->openDeadline);

        $this->assertTrue($result->claimed[0]->lastAttempt);
    }

    #[Test]
    public function reports_an_already_synced_order_with_its_quickbooks_document_without_claiming(): void
    {
        $this->givenSource([1 => self::row(1)], [1 => self::state(OrderSyncRowStatus::Synced)]);
        $this->orderSyncs->shouldNotReceive('claim');

        $result = $this->service()->claim(self::chunkRun([1]), $this->openDeadline);

        $refused = $this->onlyRefusal($result);
        $this->assertSame(SyncOutcome::AlreadySynced, $refused->outcome);
        $this->assertSame(DocType::Invoice, $refused->docType);
        $this->assertSame('INV-1', $refused->qboDocNumber);
        $this->assertSame('txn-1', $refused->qboTxnId);
    }

    #[Test]
    public function refuses_a_missing_source_order_as_not_found(): void
    {
        $this->givenSource([], []);
        $this->orderSyncs->shouldNotReceive('claim');

        $result = $this->service()->claim(self::chunkRun([7]), $this->openDeadline);

        $this->assertRefused($result, 7, SyncReasonCode::OrderNotFound);
    }

    #[Test]
    public function refuses_a_cancelled_order(): void
    {
        $this->givenSource([1 => self::row(1, OrderLifecycleStatus::Cancelled)], []);
        $this->orderSyncs->shouldNotReceive('claim');

        $result = $this->service()->claim(self::chunkRun([1]), $this->openDeadline);

        $this->assertRefused($result, 1, SyncReasonCode::Cancelled);
    }

    #[Test]
    public function refuses_a_previously_failed_order_unless_the_run_forces_a_retry(): void
    {
        $failed = [1 => self::state(OrderSyncRowStatus::Failed)];

        $this->givenSource([1 => self::row(1)], $failed);
        $this->orderSyncs->shouldNotReceive('claim');
        $this->assertRefused($this->service()->claim(self::chunkRun([1]), $this->openDeadline), 1, SyncReasonCode::PreviouslyFailed);

        $this->givenSource([1 => self::row(1)], $failed);
        $this->orderSyncs->expects('claim')
            ->with(self::REALM, 1, 5001, Mockery::on(static fn(OrderSyncClaimRulesDTO $rules): bool => $rules->forceRetry))
            ->andReturn(self::claim(1));
        $this->assertCount(1, $this->service()->claim(self::chunkRun([1], forceRetry: true), $this->openDeadline)->claimed);
    }

    #[Test]
    public function refuses_unclaimed_orders_once_the_deadline_has_passed(): void
    {
        $this->givenSource([1 => self::row(1), 2 => self::row(2)], []);
        $this->orderSyncs->shouldNotReceive('claim');

        $result = $this->service()->claim(self::chunkRun([1, 2]), Deadline::at(new DateTimeImmutable('2000-01-01 00:00:00+00')));

        $this->assertSame([], $result->claimed);
        $this->assertSame([1, 2], \array_map(static fn(OrderSyncResultDTO $r): int => $r->reference, $result->refused));
        $this->assertSame(
            [SyncReasonCode::DeadlineExceeded, SyncReasonCode::DeadlineExceeded],
            \array_map(static fn(OrderSyncResultDTO $r): ?SyncReasonCode => $r->reason, $result->refused),
        );
    }

    #[Test]
    public function a_lost_claim_rereads_the_state_and_reports_a_concurrent_sync(): void
    {
        $this->givenSource([1 => self::row(1)], []);
        $this->orderSyncs->expects('claim')->andReturnNull();
        $this->states->expects('statesFor')->with(self::REALM, [1])->andReturn([1 => self::state(OrderSyncRowStatus::Synced)]);

        $result = $this->service()->claim(self::chunkRun([1]), $this->openDeadline);

        $this->assertSame(SyncOutcome::AlreadySynced, $this->onlyRefusal($result)->outcome);
    }

    #[Test]
    public function a_lost_claim_with_no_other_refusal_is_reported_in_progress(): void
    {
        $this->givenSource([1 => self::row(1)], []);
        $this->orderSyncs->expects('claim')->andReturnNull();
        $this->states->expects('statesFor')->with(self::REALM, [1])->andReturn([]);

        $result = $this->service()->claim(self::chunkRun([1]), $this->openDeadline);

        $this->assertRefused($result, 1, SyncReasonCode::InProgress);
    }

    #[Test]
    public function a_failure_mid_chunk_hands_the_claims_so_far_to_recovery_and_rethrows(): void
    {
        $failure = new ExternalServiceUnavailableException('database');
        $this->givenSource([1 => self::row(1), 2 => self::row(2)], []);
        $this->orderSyncs->expects('claim')->with(self::REALM, 1, 5001, Mockery::any())->andReturn(self::claim(1));
        $this->orderSyncs->expects('claim')->with(self::REALM, 2, 5002, Mockery::any())->andThrow($failure);
        $this->recovery->expects('recover')->with(
            Mockery::on(static fn(array $claimed): bool => \count($claimed) === 1
                && $claimed[0] instanceof ClaimedOrderDTO
                && $claimed[0]->claim->claimToken === 'token-1'),
            $failure,
        );

        $this->expectExceptionObject($failure);

        $this->service()->claim(self::chunkRun([1, 2]), $this->openDeadline);
    }

    private function service(): OrderSyncClaimService
    {
        return new OrderSyncClaimService($this->sourceOrders, $this->states, $this->orderSyncs, $this->recovery);
    }

    /**
     * @param array<int, SourceOrderRowDTO> $rows
     * @param array<int, OrderSyncStateDTO> $states
     */
    private function givenSource(array $rows, array $states): void
    {
        $this->sourceOrders->expects('findByReferences')->andReturn($rows);
        $this->states->expects('statesFor')->with(self::REALM, Mockery::type('array'))->andReturn($states);
    }

    private function onlyRefusal(OrderClaimResult $result): OrderSyncResultDTO
    {
        $this->assertSame([], $result->claimed);
        $this->assertCount(1, $result->refused);

        return $result->refused[0];
    }

    private function assertRefused(OrderClaimResult $result, int $reference, SyncReasonCode $reason): void
    {
        $refused = $this->onlyRefusal($result);
        $this->assertSame($reference, $refused->reference);
        $this->assertSame($reason->outcome(), $refused->outcome);
        $this->assertSame($reason, $refused->reason);
    }

    /**
     * @param non-empty-list<int> $references
     */
    private static function chunkRun(array $references, int $attempt = 1, bool $forceRetry = false): OrderChunkRunDTO
    {
        return new OrderChunkRunDTO(
            new OrderSyncChunkDTO(self::REALM, $references, $forceRetry, OrderSyncTrigger::Range, self::RUN_ID),
            $attempt,
        );
    }

    private static function state(OrderSyncRowStatus $status): OrderSyncStateDTO
    {
        return new OrderSyncStateDTO($status, false, DocType::Invoice, 'INV-1', 'txn-1', null);
    }

    private static function claim(int $reference): OrderSyncClaimDTO
    {
        return new OrderSyncClaimDTO("sync-{$reference}", "token-{$reference}", 1, new DateTimeImmutable('2026-11-01 10:05:00+00'), null);
    }

    private static function row(int $reference, OrderLifecycleStatus $status = OrderLifecycleStatus::Processing): SourceOrderRowDTO
    {
        return new SourceOrderRowDTO(
            reference: $reference,
            externalId: 5000 + $reference,
            createdAt: new DateTimeImmutable('2026-11-01 10:00:00+00'),
            status: $status,
            paymentMethod: 'card',
            billing: SyncOrderFixture::contact(),
            billingEmail: 'buyer@example.test',
            billingPhone: '',
            delivery: SyncOrderFixture::contact(),
            shippingMethod: 'Next Day',
            shippingTotalNet: '0',
            shippingVatRate: null,
            comments: '',
            transactionId: '',
            lines: [],
        );
    }
}
