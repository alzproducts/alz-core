<?php

declare(strict_types=1);

namespace Tests\Unit\Application\QuickBooks\OrderSync\Resolvers;

use App\Application\QuickBooks\OrderSync\DTOs\BuiltOrderDTO;
use App\Application\QuickBooks\OrderSync\DTOs\ClaimedOrderDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncClaimDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncOutcomeDTO;
use App\Application\QuickBooks\OrderSync\DTOs\PostableDocumentDTO;
use App\Application\QuickBooks\OrderSync\DTOs\ReadyOrderDTO;
use App\Application\QuickBooks\OrderSync\DTOs\SourceOrderRowDTO;
use App\Application\QuickBooks\OrderSync\DTOs\SyncFailureDTO;
use App\Application\QuickBooks\OrderSync\Enums\SyncOutcome;
use App\Application\QuickBooks\OrderSync\Enums\SyncReasonCode;
use App\Application\QuickBooks\OrderSync\Resolvers\UnsentOrderResolver;
use App\Domain\Catalog\Order\ValueObjects\OrderLifecycleStatus;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\QuickBooks\Exceptions\QuickBooksDeadlineExceededException;
use App\Domain\QuickBooks\OrderSync\Enums\DocType;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Application\QuickBooks\OrderSync\DocumentDraftFixture;
use Tests\Unit\Application\QuickBooks\OrderSync\SyncOrderFixture;

#[CoversClass(UnsentOrderResolver::class)]
final class UnsentOrderResolverTest extends TestCase
{
    private const array RELEASED_UNAVAILABLE = [SyncOutcome::NotAttempted, SyncReasonCode::QboUnavailable, SyncReasonCode::QboUnavailable, null];

    #[Test]
    public function an_order_with_attempts_left_is_released_for_a_retry(): void
    {
        $outcomes = UnsentOrderResolver::outcomes([self::built(self::claimed())], new ExternalServiceUnavailableException('QuickBooks'));

        self::assertSame([self::RELEASED_UNAVAILABLE], self::summary($outcomes));
    }

    #[Test]
    public function an_order_on_its_last_attempt_fails_instead_of_being_released(): void
    {
        $outcomes = UnsentOrderResolver::outcomes(
            [self::built(self::claimed(lastAttempt: true))],
            new ExternalServiceUnavailableException('QuickBooks'),
        );

        self::assertSame(
            [[SyncOutcome::Failed, SyncReasonCode::QboUnavailable, SyncReasonCode::QboUnavailable, DocType::Invoice]],
            self::summary($outcomes),
        );
    }

    #[Test]
    public function an_order_that_may_already_be_in_quickbooks_keeps_its_unknown_outcome(): void
    {
        $outcomes = UnsentOrderResolver::unavailable([self::built(self::claimed(storedCode: SyncReasonCode::OutcomeUnknown))]);

        self::assertSame(
            [[SyncOutcome::Failed, SyncReasonCode::OutcomeUnknown, SyncReasonCode::QboUnavailable, DocType::Invoice]],
            self::summary($outcomes),
        );
    }

    #[Test]
    public function running_out_of_time_releases_every_order_even_on_its_last_attempt(): void
    {
        $first = self::claimed();
        $last = self::claimed(lastAttempt: true);

        $outcomes = UnsentOrderResolver::outcomes([self::built($first), self::built($last)], new QuickBooksDeadlineExceededException(0.5));

        $released = [SyncOutcome::NotAttempted, SyncReasonCode::DeadlineExceeded, SyncReasonCode::DeadlineExceeded, null];
        self::assertSame([$released, $released], self::summary($outcomes));
        self::assertSame([$first, $last], self::orders($outcomes));
    }

    #[Test]
    public function orders_ready_to_post_follow_the_same_rules(): void
    {
        $first = self::claimed();
        $last = self::claimed(lastAttempt: true);

        $outcomes = UnsentOrderResolver::unavailableReady([self::ready($first), self::ready($last)]);

        self::assertSame(
            [
                self::RELEASED_UNAVAILABLE,
                [SyncOutcome::Failed, SyncReasonCode::QboUnavailable, SyncReasonCode::QboUnavailable, DocType::SalesReceipt],
            ],
            self::summary($outcomes),
        );
        self::assertSame([$first, $last], self::orders($outcomes));
    }

    /**
     * @param list<OrderSyncOutcomeDTO> $outcomes
     *
     * @return list<array{SyncOutcome, SyncReasonCode, SyncReasonCode, DocType|null}>
     */
    private static function summary(array $outcomes): array
    {
        return \array_map(static function (OrderSyncOutcomeDTO $outcome): array {
            self::assertInstanceOf(SyncFailureDTO::class, $outcome->detail);

            return [$outcome->outcome, $outcome->detail->code, $outcome->detail->loggedCode, $outcome->docType];
        }, $outcomes);
    }

    /**
     * @param list<OrderSyncOutcomeDTO> $outcomes
     *
     * @return list<ClaimedOrderDTO>
     */
    private static function orders(array $outcomes): array
    {
        return \array_map(static fn(OrderSyncOutcomeDTO $outcome): ClaimedOrderDTO => $outcome->order, $outcomes);
    }

    private static function built(ClaimedOrderDTO $order): BuiltOrderDTO
    {
        return new BuiltOrderDTO($order, DocumentDraftFixture::invoice());
    }

    private static function ready(ClaimedOrderDTO $order): ReadyOrderDTO
    {
        return new ReadyOrderDTO($order, new PostableDocumentDTO(DocumentDraftFixture::receipt(), DocumentDraftFixture::refs()));
    }

    private static function claimed(bool $lastAttempt = false, ?SyncReasonCode $storedCode = null): ClaimedOrderDTO
    {
        return new ClaimedOrderDTO(
            new SourceOrderRowDTO(
                reference: 1,
                externalId: 1,
                createdAt: new DateTimeImmutable('2026-11-01 10:00:00+00'),
                status: OrderLifecycleStatus::Processing,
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
            ),
            new OrderSyncClaimDTO('sync-1', 'token-1', 1, new DateTimeImmutable('2026-11-01 10:05:00+00'), $storedCode),
            $lastAttempt,
        );
    }
}
