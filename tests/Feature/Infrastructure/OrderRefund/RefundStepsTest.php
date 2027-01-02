<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\OrderRefund;

use App\Application\OrderRefund\UseCases\RetryFailedRefundUseCase;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\OrderRefund\Enums\RefundStep;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Jobs\OrderRefund\ProcessRefundStepJob;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\MakesStaffRefunds;
use Tests\TestCase;

#[CoversNothing]
final class RefundStepsTest extends TestCase
{
    use DatabaseTransactions;
    use MakesStaffRefunds;

    private int $nextNumOrderId = 910300000;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRefunds();
    }

    #[Test]
    public function a_made_refund_runs_every_later_step_once_in_order(): void
    {
        $this->bookRefund();
        $this->start();
        $this->runJobs();

        self::assertSame(['linnworks', 'status', 'receipt'], $this->queuedSteps());
        self::assertSame([self::REFUND], $this->linnworks->actioned);
        self::assertSame([['status' => 77, 'sendEmail' => true]], $this->shopwired->statusPosts);
        self::assertCount(1, $this->receipts->created);
        self::assertSame([], $this->failedSteps());
    }

    #[Test]
    public function a_refund_of_the_whole_order_sets_the_refunded_status(): void
    {
        $this->bookRefund(12000);
        $this->start();
        $this->runJobs();

        self::assertSame([['status' => 78, 'sendEmail' => true]], $this->shopwired->statusPosts);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function refusals(): iterable
    {
        foreach ([400, 401, 403, 404, 409, 422, 429] as $status) {
            yield (string) $status => [$status];
        }
    }

    #[Test]
    #[DataProvider('refusals')]
    public function no_later_step_runs_after_a_refused_refund(int $status): void
    {
        $this->bookRefund();
        $this->shopwired->refundAnswer = $status;
        $this->shopwired->makesRefund = false;
        $this->start();
        $this->runJobs();
        $this->sweepAfterMinutes(600);

        self::assertSame('refused', $this->state());
        self::assertSame(['shopwired'], $this->failedSteps());
        self::assertCount(1, $this->shopwired->refundPosts);
        self::assertSame([], $this->queuedSteps());
        self::assertSame([[], [], 0], [$this->linnworks->actioned, $this->shopwired->statusPosts, $this->receipts->lookups]);
    }

    #[Test]
    public function a_failed_receipt_is_retried_alone(): void
    {
        $sale = $this->receipts->sale;
        $this->receipts->sale = null;
        $this->bookRefund();
        $this->start();
        $this->runJobsAfterWaitingForSale();
        self::assertSame(['receipt'], $this->failedSteps());

        $this->receipts->sale = $sale;
        $this->app->make(RetryFailedRefundUseCase::class)->execute($this->failedRefundId(), \now()->toDateTimeImmutable());
        $this->runJobs();

        self::assertSame(['linnworks', 'status', 'receipt', 'receipt'], $this->queuedSteps());
        self::assertCount(1, $this->receipts->created);
        self::assertSame([1, 1, 1], [\count($this->shopwired->refundPosts), \count($this->linnworks->actioned), \count($this->shopwired->statusPosts)]);
        self::assertSame([], $this->failedSteps());
    }

    #[Test]
    public function a_refused_linnworks_step_is_listed_and_the_rest_carry_on(): void
    {
        $this->linnworks->actionFailure = new InvalidApiRequestException('Linnworks', 'refused');
        $this->bookRefund();
        $this->start();
        $this->runJobs();

        self::assertSame(['linnworks'], $this->failedSteps());
        self::assertCount(1, $this->shopwired->statusPosts);
        self::assertCount(1, $this->receipts->created);
    }

    #[Test]
    public function steps_already_done_elsewhere_are_not_done_again(): void
    {
        $this->bookRefund();
        $this->start();
        $this->runJobs();
        DB::table('shopwired.staff_refunds')->update(['linnworks_actioned_at' => null, 'status_set_at' => null, 'receipt_created_at' => null]);
        $this->shopwired->statusName = 'Part Refunded';

        $this->sweepAfterMinutes(301);

        self::assertSame([1, 1, 1], [\count($this->linnworks->actioned), \count($this->shopwired->statusPosts), \count($this->receipts->created)]);
        self::assertNotNull(DB::table('shopwired.staff_refunds')->value('receipt_created_at'));
    }

    #[Test]
    public function a_refund_already_made_in_the_dashboard_is_matched_once_and_never_posted(): void
    {
        $this->shopwired->paymentMethod = 'ShopWired Payments';
        $made = $this->shopwired->addRefund(19.95, 'Damaged');
        $this->bookRefund(1995);
        $this->bookRefund(1995, self::OTHER_REFUND);

        $this->start();
        $this->runJobs();
        $this->start(self::OTHER_REFUND);
        $this->runJobs();

        self::assertSame(['made', 'refused'], [$this->state(), $this->state(self::OTHER_REFUND)]);
        self::assertSame([$made], DB::table('shopwired.staff_refunds')->whereNotNull('shopwired_refund_id')->pluck('shopwired_refund_id')->all());
        self::assertSame([], $this->shopwired->refundPosts);
        self::assertSame([self::REFUND], $this->linnworks->actioned);
    }

    #[Test]
    public function a_dashboard_refund_of_another_amount_is_not_matched(): void
    {
        $this->shopwired->paymentMethod = 'ShopWired Payments';
        $this->shopwired->addRefund(19.94, 'Damaged');
        $this->bookRefund(1995);

        $this->start();
        $this->runJobs();

        self::assertSame('refused', $this->state());
        self::assertSame([], $this->queuedSteps());
    }

    #[Test]
    public function a_refused_refund_settled_in_the_dashboard_is_not_matched_to_the_next_equal_one(): void
    {
        $this->shopwired->paymentMethod = 'ShopWired Payments';
        $this->bookRefund(1995);
        $this->start();
        $this->runJobs();
        $this->shopwired->addRefund(19.95, 'Damaged');
        $this->linnworks->action(self::REFUND, new Guid($this->linnworksOrderId));

        $this->bookRefund(1995, self::OTHER_REFUND);
        $this->start(self::OTHER_REFUND);
        $this->runJobs();

        self::assertSame('refused', $this->state(self::OTHER_REFUND));
        self::assertSame([], $this->queuedSteps());
    }

    #[Test]
    public function the_receipt_waits_for_a_sale_not_yet_in_quickbooks(): void
    {
        $sale = $this->receipts->sale;
        $this->receipts->sale = null;
        $this->bookRefund();
        $id = $this->start();
        $this->runJobsExceptReceipt();

        $waiting = $this->work(new ProcessRefundStepJob($id, RefundStep::Receipt));
        self::assertTrue($waiting->isReleased());
        self::assertSame([], $this->failedSteps());

        $this->receipts->sale = $sale;
        $this->workAgain($waiting);
        self::assertCount(1, $this->receipts->created);
    }
}
