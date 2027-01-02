<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\OrderRefund;

use App\Domain\Exceptions\ValidationFailedException;
use App\Infrastructure\Jobs\OrderRefund\ProcessOrderRefundJob;
use App\Infrastructure\Shopwired\ShopwiredRateLimiter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\DB;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\MakesStaffRefunds;
use Tests\Support\Shopwired\ScriptedLimiterRedis;
use Tests\TestCase;

#[CoversNothing]
final class RefundSentOnceTest extends TestCase
{
    use DatabaseTransactions;
    use MakesStaffRefunds;

    private int $nextNumOrderId = 910100000;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRefunds();
    }

    #[Test]
    public function a_refund_is_posted_with_its_amount_and_linnworks_id(): void
    {
        $this->bookRefund(1995);
        $this->start();
        $this->runJobs();

        self::assertSame([['amount' => 19.95, 'comment' => 'Linnworks refund 770001']], $this->shopwired->refundPosts);
        self::assertSame('made', $this->state());
    }

    /**
     * @return iterable<string, array{int|null}>
     */
    public static function unclearAnswers(): iterable
    {
        yield 'timeout' => [null];
        yield '408' => [408];
        yield '500' => [500];
        yield '502' => [502];
        yield '503' => [503];
        yield '504' => [504];
        yield '599' => [599];
    }

    #[Test]
    #[DataProvider('unclearAnswers')]
    public function an_unclear_answer_leaves_the_refund_unconfirmed_after_one_post(?int $answer): void
    {
        $this->bookRefund();
        $this->shopwired->refundAnswer = $answer;
        $this->shopwired->makesRefund = false;

        $this->start();
        $this->runJobs();
        self::assertSame('unconfirmed', $this->state());
        $this->sweepAfterMinutes(2);

        self::assertSame('unconfirmed', $this->state());
        self::assertCount(1, $this->shopwired->refundPosts);
        self::assertSame([], $this->queuedSteps());
    }

    #[Test]
    public function a_refund_left_sending_by_a_dead_worker_is_looked_up_not_posted(): void
    {
        $this->bookRefund();
        $this->start();
        DB::table('shopwired.staff_refunds')->update(['state' => 'sending', 'sending_at' => \now()]);
        $this->shopwired->reads = 0;

        $this->sweepAfterMinutes(6);

        self::assertSame('unconfirmed', $this->state());
        self::assertSame(1, $this->shopwired->reads);
        self::assertSame([], $this->shopwired->refundPosts);
    }

    #[Test]
    public function a_send_that_times_out_in_its_worker_is_unconfirmed(): void
    {
        $this->bookRefund();
        $id = $this->start();
        DB::table('shopwired.staff_refunds')->update(['state' => 'sending', 'sending_at' => \now()]);

        new ProcessOrderRefundJob($id)->failed(new TimeoutExceededException());

        self::assertSame('unconfirmed', $this->state());
        self::assertSame([], $this->shopwired->refundPosts);
    }

    #[Test]
    public function starting_the_same_refund_twice_makes_one_post(): void
    {
        $this->bookRefund();

        $first = $this->start();
        $second = $this->start();
        $this->runJobs();
        $third = $this->start();
        $this->runJobs();
        $this->work(new ProcessOrderRefundJob($first));

        self::assertSame([$first, $first], [$second, $third]);
        self::assertCount(1, $this->shopwired->refundPosts);
    }

    #[Test]
    public function an_unconfirmed_refund_found_on_the_order_by_its_linnworks_id_becomes_made(): void
    {
        $this->bookRefund();
        $this->shopwired->refundAnswer = 504;
        $this->shopwired->makesRefund = false;
        $this->start();
        $this->runJobs();
        self::assertSame('unconfirmed', $this->state());

        $shopwiredRefundId = $this->shopwired->addRefund(19.95, 'Linnworks refund ' . self::REFUND);
        $this->sweepAfterMinutes(1);

        self::assertSame('made', $this->state());
        self::assertSame($shopwiredRefundId, DB::table('shopwired.staff_refunds')->value('shopwired_refund_id'));
        self::assertCount(1, $this->shopwired->refundPosts);
    }

    #[Test]
    public function a_refund_with_no_free_slot_is_sent_later(): void
    {
        $this->bookRefund();
        $this->app->instance(ShopwiredRateLimiter::class, ScriptedLimiterRedis::limiter([0, 60_000]));
        $this->start();
        $this->runJobs();

        self::assertSame(['queued', []], [$this->state(), $this->shopwired->refundPosts]);
        $this->sweepAfterMinutes(2);
        self::assertSame('made', $this->state());
        self::assertCount(1, $this->shopwired->refundPosts);
    }

    #[Test]
    public function a_second_refund_on_the_order_waits_for_an_unconfirmed_one(): void
    {
        $this->bookRefund(1000);
        $this->bookRefund(2000, self::OTHER_REFUND);
        $this->shopwired->refundAnswer = 504;
        $this->shopwired->makesRefund = false;
        $this->start();
        $this->runJobs();

        $this->start(self::OTHER_REFUND);
        $this->runJobs();
        self::assertSame(['unconfirmed', 'queued'], [$this->state(), $this->state(self::OTHER_REFUND)]);
        self::assertCount(1, $this->shopwired->refundPosts);

        $this->shopwired->refundAnswer = 201;
        $this->shopwired->makesRefund = true;
        $this->shopwired->addRefund(10.0, 'Linnworks refund ' . self::REFUND);
        $this->sweepAfterMinutes(2);
        $this->sweepAfterMinutes(2);

        self::assertSame(['made', 'made'], [$this->state(), $this->state(self::OTHER_REFUND)]);
        self::assertCount(2, $this->shopwired->refundPosts);
    }

    /**
     * @return iterable<string, array{string, string, int, string}>
     */
    public static function blockedRefunds(): iterable
    {
        yield 'more than the order total' => ['PayPal', '2026-12-20T10:00:00+00:00', 12001, 'more than what remains'];
        yield 'credit account' => ['Credit', '2026-12-20T10:00:00+00:00', 1995, 'refunded by hand'];
        yield 'PayPal at 180 days' => ['PayPal', '2026-06-25T10:00:00+00:00', 1995, 'PayPal refuses'];
        yield 'ShopWired Payments not yet refunded' => ['ShopWired Payments', '2026-12-20T10:00:00+00:00', 1995, 'dashboard first'];
    }

    #[Test]
    #[DataProvider('blockedRefunds')]
    public function a_blocked_refund_is_never_posted(string $paymentMethod, string $created, int $pence, string $reason): void
    {
        $this->shopwired->paymentMethod = $paymentMethod;
        $this->shopwired->created = $created;
        $this->bookRefund($pence);

        $this->start();
        $this->runJobs();

        self::assertSame('refused', $this->state());
        self::assertSame([], $this->shopwired->refundPosts);
        self::assertStringContainsString($reason, (string) DB::table('shopwired.failed_refunds')->value('reason'));
    }

    #[Test]
    public function a_refund_of_an_order_shopwired_does_not_have_is_not_started(): void
    {
        $this->linnworksOrderId = $this->linnworksOrder(null, 'AMAZON-1');
        $this->bookRefund();

        $this->expectException(ValidationFailedException::class);
        $this->start();
    }

    #[Test]
    public function a_long_wait_behind_another_refund_does_not_count_as_failed_checks(): void
    {
        $this->bookRefund(1000);
        $this->bookRefund(2000, self::OTHER_REFUND);
        $this->shopwired->refundAnswer = 504;
        $this->shopwired->makesRefund = false;
        $this->start();
        $this->runJobs();
        $this->start(self::OTHER_REFUND);
        foreach ([1, 4, 10, 15, 30] as $minutes) {
            $this->sweepAfterMinutes($minutes);
        }
        self::assertSame(['missing', 'queued'], [$this->state(), $this->state(self::OTHER_REFUND)]);

        $this->shopwired->readAnswer = 500;
        $this->sweepAfterMinutes(2);

        self::assertSame('queued', $this->state(self::OTHER_REFUND));
    }
}
