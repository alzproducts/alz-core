<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Controllers;

use App\Infrastructure\Jobs\OrderRefund\ProcessOrderRefundJob;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\MakesStaffRefunds;
use Tests\Feature\Concerns\SendsRoleTokens;
use Tests\TestCase;

#[CoversNothing]
final class RefundRoutesTest extends TestCase
{
    use DatabaseTransactions;
    use MakesStaffRefunds;
    use SendsRoleTokens;

    private int $nextNumOrderId = 910500000;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRefunds();
        $this->fakeSupabaseJwks();
    }

    #[Test]
    public function staff_list_the_booked_refunds(): void
    {
        $this->bookRefund(1995);

        $this->asRole('standard')->getJson('/api/refunds')->assertOk()->assertExactJson(['data' => [[
            'linnworks_refund_id' => self::REFUND,
            'booked_at' => '2026-12-21T09:00:00+00:00',
            'amount_pence' => 1995,
            'order_external_id' => self::ORDER,
            'order_reference' => self::REFERENCE,
            'started' => null,
        ]]]);
    }

    #[Test]
    public function staff_preview_a_refund_without_sending_it(): void
    {
        $this->shopwired->addRefund(20.0, 'Earlier');
        $this->bookRefund(1995);

        $this->asRole('standard')->getJson('/api/refunds/' . self::REFUND)->assertOk()->assertJson(['data' => [
            'payment_method' => 'PayPal',
            'refunded_pence' => 2000,
            'remaining_pence' => 10000,
            'action' => 'send',
            'block' => null,
        ]]);
        self::assertSame([], $this->shopwired->refundPosts);
    }

    #[Test]
    public function a_blocked_preview_says_why(): void
    {
        $this->bookRefund(12001);

        $this->asRole('standard')->getJson('/api/refunds/' . self::REFUND)->assertOk()
            ->assertJsonPath('data.action', 'blocked')
            ->assertJsonPath('data.block.code', 'more_than_remains');
    }

    #[Test]
    public function starting_queues_the_refund_and_answers_at_once(): void
    {
        $this->bookRefund(1995);

        $this->asRole('standard')->postJson('/api/refunds/' . self::REFUND . '/start')->assertStatus(202)
            ->assertJsonPath('data.state', 'queued')
            ->assertJsonPath('data.amount_pence', 1995);

        Queue::assertPushed(ProcessOrderRefundJob::class, 1);
        self::assertSame([], $this->shopwired->refundPosts);
    }

    #[Test]
    public function a_refund_linnworks_does_not_have_is_refused(): void
    {
        $this->asRole('standard')->postJson('/api/refunds/5/start')->assertUnprocessable();
        $this->asRole('standard')->getJson('/api/refunds/5')->assertNotFound();
        Queue::assertNothingPushed();
    }

    #[Test]
    public function staff_list_and_retry_a_failed_refund(): void
    {
        $this->shopwired->refundAnswer = 422;
        $this->shopwired->makesRefund = false;
        $this->bookRefund(1995);
        $this->start();
        $this->runJobs();

        $this->asRole('standard')->getJson('/api/refunds/failed')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.step', 'shopwired')
            ->assertJsonPath('data.0.refund.linnworks_refund_id', self::REFUND);

        $this->asRole('standard')->postJson("/api/refunds/failed/{$this->failedRefundId()}/retry")->assertStatus(202);

        self::assertSame('queued', $this->state());
        self::assertSame(0, DB::table('shopwired.failed_refunds')->count());
    }

    #[Test]
    public function retrying_an_unknown_failure_is_not_found(): void
    {
        $this->asRole('standard')->postJson('/api/refunds/failed/' . Str::uuid()->toString() . '/retry')->assertNotFound();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function routes(): iterable
    {
        yield 'list' => ['GET', '/api/refunds'];
        yield 'preview' => ['GET', '/api/refunds/' . self::REFUND];
        yield 'start' => ['POST', '/api/refunds/' . self::REFUND . '/start'];
        yield 'failed' => ['GET', '/api/refunds/failed'];
        yield 'retry' => ['POST', '/api/refunds/failed/0f8fad5b-d9cb-469f-a165-70867728950e/retry'];
    }

    #[Test]
    #[DataProvider('routes')]
    public function non_staff_are_refused(string $method, string $url): void
    {
        $this->bookRefund(1995);

        $this->asRole('guest')->json($method, $url)->assertForbidden();
        Queue::assertNothingPushed();
    }
}
