<?php

declare(strict_types=1);

namespace Tests\Advanced\OrderSync;

use App\Application\Contracts\LockManagerInterface;
use App\Application\Contracts\QuickBooks\OrderSyncSettingsInterface;
use App\Application\Contracts\QuickBooks\QuickBooksAccessTokenCacheInterface;
use App\Application\Contracts\QuickBooks\QuickBooksConnectionRepositoryInterface;
use App\Application\Contracts\QuickBooks\QuickBooksOAuthClientInterface;
use App\Application\QuickBooks\OrderSync\DTOs\DocumentRunLabelsDTO;
use App\Application\QuickBooks\OrderSync\Enums\OrderSyncRowStatus;
use App\Application\QuickBooks\Services\QuickBooksTokenService;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Tests\Advanced\Runner\AbstractPropertyTestCase;

/**
 * Known gap, left out: a forced retry by a person, made before a timed-out post lands, can create a second document (COR-347).
 */
#[CoversNothing]
final class OrderSyncOnceProperties extends AbstractPropertyTestCase
{
    #[Test]
    public function an_order_never_gets_two_documents_when_no_post_lands_late(): void
    {
        $this->checkHistories(
            new SyncStepCodes(StepAction::cases(), WorkerFailure::withoutLatePosts()),
            self::assertAtMostOneDocumentEach(...),
        );
    }

    #[Test]
    public function automatic_runs_never_post_twice_even_when_a_post_lands_late(): void
    {
        $this->checkHistories(
            new SyncStepCodes(StepAction::withoutForcedRuns(), WorkerFailure::cases()),
            self::assertAtMostOneDocumentEach(...),
        );
    }

    /**
     * intentional: the rule above draws this history too rarely to notice a shorter lease margin.
     */
    #[Test]
    public function a_dying_workers_late_post_always_lands_before_its_lease_ends(): void
    {
        $this->checkHistories(
            new SyncStepCodes(
                [StepAction::ScheduledRun, StepAction::ShortWait, StepAction::WaitPastDeadline],
                [WorkerFailure::DiesAndLandsLate],
            ),
            self::assertAtMostOneDocumentEach(...),
        );
    }

    #[Test]
    public function one_clean_retry_finishes_every_order(): void
    {
        $this->checkHistories(
            new SyncStepCodes(StepAction::cases(), WorkerFailure::withoutLatePosts()),
            static function (OrderSyncHistory $history, string $steps): void {
                $history->retryCleanly();

                foreach ($history->orders->notCancelled() as $reference) {
                    $state = $history->table->states([$reference])[$reference] ?? null;

                    self::assertSame(OrderSyncRowStatus::Synced, $state?->status, "Order {$reference} is not synced after: {$steps}");
                    self::assertSame([$state->qboTxnId], $history->quickBooks->documentIdsOf($reference), "Documents of order {$reference} after: {$steps}");
                }
            },
        );
    }

    /**
     * @param Closure(OrderSyncHistory, string): void $rule given the history and its steps in words
     */
    private function checkHistories(SyncStepCodes $codes, Closure $rule): void
    {
        $settings = self::createConfiguredStub(OrderSyncSettingsInterface::class, [
            'backfillFloor' => new DateTimeImmutable('2026-01-01'),
            'runLabels' => DocumentRunLabelsDTO::none(),
        ]);
        $tokens = $this->tokens();

        $this->property(
            static function (array $history) use ($codes, $rule, $settings, $tokens): void {
                $steps = $codes->steps($history);
                $played = new OrderSyncHistory($settings, $tokens);
                $played->play($steps);

                $rule($played, \implode(' | ', \array_map(static fn(SyncStep $step): string => $step->describe(), $steps)));
            },
            new StepCodeList($codes),
        );
    }

    private function tokens(): QuickBooksTokenService
    {
        return new QuickBooksTokenService(
            self::createStub(QuickBooksOAuthClientInterface::class),
            self::createStub(QuickBooksConnectionRepositoryInterface::class),
            self::createStub(QuickBooksAccessTokenCacheInterface::class),
            self::createStub(LockManagerInterface::class),
            new NullLogger(),
        );
    }

    private static function assertAtMostOneDocumentEach(OrderSyncHistory $history, string $steps): void
    {
        foreach (SourceOrders::REFERENCES as $reference) {
            self::assertLessThanOrEqual(1, \count($history->quickBooks->documentIdsOf($reference)), "Order {$reference} has two documents after: {$steps}");
        }
    }
}
