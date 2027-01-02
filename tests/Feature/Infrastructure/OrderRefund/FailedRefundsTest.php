<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\OrderRefund;

use App\Application\OrderRefund\UseCases\ConfirmRefundFromShopwiredUseCase;
use App\Application\OrderRefund\UseCases\RetryFailedRefundUseCase;
use App\Domain\Catalog\Order\ValueObjects\OrderRefund;
use App\Domain\Notifications\Events\ManagerAlertEvent;
use App\Domain\ValueObjects\Guid;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\MakesStaffRefunds;
use Tests\TestCase;

#[CoversNothing]
final class FailedRefundsTest extends TestCase
{
    use DatabaseTransactions;
    use MakesStaffRefunds;

    private int $nextNumOrderId = 910200000;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRefunds();
    }

    #[Test]
    public function a_refund_missing_after_the_last_look_adds_one_row_and_one_alert(): void
    {
        Event::fake([ManagerAlertEvent::class]);
        $this->sendUnconfirmed();
        foreach ([1, 4, 10, 15] as $minutes) {
            $this->sweepAfterMinutes($minutes);
        }
        self::assertSame([], $this->failedSteps());

        $this->sweepAfterMinutes(30);
        $this->sweepAfterMinutes(30);

        self::assertSame('missing', $this->state());
        self::assertSame(['shopwired'], $this->failedSteps());
        self::assertCount(1, $this->shopwired->refundPosts);
        Event::assertDispatchedTimes(ManagerAlertEvent::class, 1);
    }

    #[Test]
    public function looks_that_cannot_read_the_order_do_not_count(): void
    {
        $this->sendUnconfirmed();
        $this->shopwired->readAnswer = 500;
        foreach ([1, 4, 10, 15, 30, 60] as $minutes) {
            $this->sweepAfterMinutes($minutes);
        }

        self::assertSame('unconfirmed', $this->state());
        self::assertSame([], $this->failedSteps());
    }

    #[Test]
    public function retry_makes_no_post_when_shopwired_shows_the_refund(): void
    {
        $this->sendUntilMissing();
        $this->shopwired->addRefund(19.95, 'Linnworks refund ' . self::REFUND);

        $this->retry();

        self::assertCount(1, $this->shopwired->refundPosts);
        self::assertSame('made', $this->state());
        self::assertSame([], $this->failedSteps());
    }

    #[Test]
    public function retry_makes_no_post_when_shopwired_cannot_be_read(): void
    {
        $this->sendUntilMissing();
        $this->shopwired->readAnswer = 500;

        $this->retry();
        $this->sweepAfterMinutes(2);

        self::assertCount(1, $this->shopwired->refundPosts);
        self::assertSame('queued', $this->state());
    }

    #[Test]
    public function a_retry_that_never_reads_the_order_is_listed_again_unsent(): void
    {
        $this->sendUntilMissing();
        $this->shopwired->readAnswer = 500;
        $this->retry();

        $this->sweepAfterMinutes(61);

        self::assertCount(1, $this->shopwired->refundPosts);
        self::assertSame(['refused', ['shopwired']], [$this->state(), $this->failedSteps()]);
    }

    #[Test]
    public function retry_posts_when_the_order_lacks_the_refund(): void
    {
        $this->sendUntilMissing();
        $this->shopwired->refundAnswer = 201;
        $this->shopwired->makesRefund = true;

        $this->retry();

        self::assertCount(2, $this->shopwired->refundPosts);
        self::assertSame('made', $this->state());
    }

    #[Test]
    public function a_missing_refund_that_shows_up_later_carries_on_by_itself(): void
    {
        $this->sendUntilMissing();
        $id = $this->shopwired->addRefund(19.95, 'Linnworks refund ' . self::REFUND);

        $this->app->make(ConfirmRefundFromShopwiredUseCase::class)->execute(
            IntId::from(self::ORDER),
            new OrderRefund($id, 'Linnworks refund ' . self::REFUND, 19.95, new DateTimeImmutable()),
        );
        $this->runJobs();

        self::assertSame(['made', []], [$this->state(), $this->failedSteps()]);
        self::assertSame(['linnworks', 'status', 'receipt'], $this->queuedSteps());
        self::assertCount(1, $this->shopwired->refundPosts);
    }

    private function sendUnconfirmed(): void
    {
        $this->bookRefund();
        $this->shopwired->refundAnswer = 504;
        $this->shopwired->makesRefund = false;
        $this->start();
        $this->runJobs();
        self::assertSame('unconfirmed', $this->state());
    }

    private function sendUntilMissing(): void
    {
        $this->sendUnconfirmed();
        foreach ([1, 4, 10, 15, 30] as $minutes) {
            $this->sweepAfterMinutes($minutes);
        }
        self::assertSame(1, DB::table('shopwired.failed_refunds')->count());
    }

    private function retry(): void
    {
        $this->app->make(RetryFailedRefundUseCase::class)->execute($this->failedRefundId(), \now()->toDateTimeImmutable());
        $this->runJobs();
    }

    #[Test]
    public function retrying_a_refund_settled_by_hand_takes_it_off_the_list(): void
    {
        $this->sendUntilMissing();
        $this->linnworks->action(self::REFUND, new Guid($this->linnworksOrderId));

        $this->retry();

        self::assertSame([], $this->failedSteps());
        self::assertCount(1, $this->shopwired->refundPosts);
        self::assertSame([], $this->queuedSteps());
    }

    #[Test]
    public function a_refund_shopwired_shows_for_another_amount_keeps_that_amount_and_makes_no_receipt(): void
    {
        $this->sendUntilMissing();
        $this->shopwired->addRefund(10.0, 'Linnworks refund ' . self::REFUND);

        $this->retry();

        self::assertSame(1000, DB::table('shopwired.staff_refunds')->value('amount_pence'));
        self::assertSame(['made', ['receipt']], [$this->state(), $this->failedSteps()]);
        self::assertSame([], $this->receipts->created);
    }
}
