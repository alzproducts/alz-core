<?php

declare(strict_types=1);

namespace Tests\Feature\Concerns;

use App\Application\Contracts\OrderRefund\LinnworksRefundClientInterface;
use App\Application\Contracts\OrderRefund\RefundReceiptClientInterface;
use App\Application\Contracts\QuickBooks\QuickBooksAccessTokenCacheInterface;
use App\Application\Contracts\QuickBooks\QuickBooksConnectionRepositoryInterface;
use App\Application\Contracts\QuickBooks\QuickBooksOrderPostingInterface;
use App\Application\OrderRefund\DTOs\OriginalSaleDTO;
use App\Application\OrderRefund\UseCases\StartRefundUseCase;
use App\Application\QuickBooks\Results\QuickBooksConnectionDTO;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\OrderRefund\Enums\RefundStep;
use App\Infrastructure\Jobs\OrderRefund\ProcessRefundStepJob;
use App\Infrastructure\Jobs\OrderRefund\ReconcileRefundsJob;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use LogicException;
use Tests\Fixtures\OrderRefund\FakeLinnworksRefunds;
use Tests\Fixtures\OrderRefund\FakeRefundReceipts;
use Tests\Fixtures\QuickBooks\FakeQuickBooksOrderPosting;
use Tests\Support\Shopwired\FakeShopwiredOrder;
use Throwable;

/**
 * One £120 ShopWired order with its Linnworks order, and refunds of it run through the real jobs.
 *
 * The using class declares `private int $nextNumOrderId` at a range no other test seeds.
 */
trait MakesStaffRefunds
{
    use RunsQueuedJobs;
    use SeedsRelatedLinnworksOrders;

    protected const int ORDER = 910000001;

    protected const int REFERENCE = 910000002;

    protected const int REFUND = 770001;

    protected const int OTHER_REFUND = 770002;

    protected const string REALM = '9130000000000001';

    private string $linnworksOrderId;

    private FakeShopwiredOrder $shopwired;

    private FakeLinnworksRefunds $linnworks;

    private FakeRefundReceipts $receipts;

    /** @var array<int, true> by object ID */
    private array $ranJobs = [];

    private function setUpRefunds(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00', 'UTC'));
        Queue::fake();
        Sleep::fake();
        $this->shopwired = FakeShopwiredOrder::install(self::ORDER);
        $this->linnworks = new FakeLinnworksRefunds();
        $this->receipts = new FakeRefundReceipts();
        $this->app->instance(LinnworksRefundClientInterface::class, $this->linnworks);
        $this->app->instance(RefundReceiptClientInterface::class, $this->receipts);
        $this->app->instance(QuickBooksOrderPostingInterface::class, new FakeQuickBooksOrderPosting());

        $this->shopwiredOrder(self::ORDER, self::REFERENCE);
        $this->linnworksOrderId = $this->linnworksOrder((string) self::ORDER, 'A' . self::REFERENCE);
        $this->knownStatus(self::ORDER + 10, 'Part Refunded', 77);
        $this->knownStatus(self::ORDER + 11, 'Refunded', 78);
        $this->connectQuickBooks();
    }

    private function knownStatus(int $externalId, string $name, int $statusId): void
    {
        $this->shopwiredOrder($externalId, $externalId, placedAt: '2026-12-31 10:00:00+00');
        DB::table('shopwired.orders')->where('external_id', $externalId)->update(['status_name' => $name, 'status_id' => $statusId]);
    }

    private function connectQuickBooks(): void
    {
        \config(['quickbooks.realm_id' => self::REALM]);
        DB::table('public.quickbooks_connections')->where('environment', 'sandbox')->delete();
        foreach (['tax.standard' => 'vat-20', 'tax.zero' => 'vat-0', 'tax.eu_goods' => 'vat-eu-goods', 'tax.eu_shipping' => 'vat-eu-shipping'] as $key => $ref) {
            DB::table('quickbooks.mappings')->where('key', $key)->update(['qbo_ref_id' => $ref, 'qbo_ref_name' => $ref, 'realm_id' => self::REALM]);
        }
        $this->app->make(QuickBooksConnectionRepositoryInterface::class)->save(new QuickBooksConnectionDTO(
            refreshToken: new ApiKeyToken('test-refresh-token'),
            refreshTokenExpiresAt: CarbonImmutable::now()->addDays(100),
            refreshTokenHardExpiresAt: null,
        ));
        $this->app->make(QuickBooksAccessTokenCacheInterface::class)->put(new ApiKeyToken('test-access-token'), CarbonImmutable::now()->addDay());
        $this->receipts->sale = self::sale();
    }

    /**
     * @param array<array-key, non-empty-string> $taxCodeIds by QuickBooks item ID
     * @param non-empty-string|null $shippingTaxCodeId
     */
    private static function sale(array $taxCodeIds = [], ?string $shippingTaxCodeId = null): OriginalSaleDTO
    {
        return new OriginalSaleDTO('customer-1', 'method-1', 'account-1', null, 'United Kingdom', $shippingTaxCodeId, $taxCodeIds);
    }

    /**
     * Books a refund of one order line with 20% VAT.
     */
    private function bookRefund(int $pence = 1995, int $id = self::REFUND): void
    {
        $this->linnworks->book($id, $this->linnworksOrderId, [FakeLinnworksRefunds::goods($pence, $this->orderLine('SKU-' . $id, '20'))]);
    }

    private function orderLine(string $sku, string $vatRate): string
    {
        $rowId = $this->linnworksItem($this->linnworksOrderId, $sku, '1.00');
        DB::table('linnworks.order_items')->where('row_id', $rowId)->update(['tax_rate' => $vatRate]);

        return $rowId;
    }

    /**
     * @return string the staff refund's ID
     */
    private function start(int $id = self::REFUND): string
    {
        return $this->app->make(StartRefundUseCase::class)->execute($id, CarbonImmutable::now()->toDateTimeImmutable())->id;
    }

    /**
     * Runs each queued refund job, and those they queue, to the end.
     */
    private function runJobs(): void
    {
        while (($job = $this->waitingJobs()[0] ?? null) !== null) {
            $this->ranJobs[\spl_object_id($job)] = true;
            $this->runToEnd($job);
        }
    }

    /**
     * Runs each job up to the receipt, which is left queued.
     */
    private function runJobsExceptReceipt(): void
    {
        while (($job = $this->waitingJobs()[0] ?? null) !== null && ! ($job instanceof ProcessRefundStepJob && $job->step === RefundStep::Receipt)) {
            $this->ranJobs[\spl_object_id($job)] = true;
            $this->runToEnd($job);
        }
    }

    /**
     * Runs the receipt step once the wait for a missing sale is over.
     */
    private function runJobsAfterWaitingForSale(): void
    {
        $this->runJobsExceptReceipt();
        $this->travel(181)->minutes();
        $this->runJobs();
    }

    private function runToEnd(ShouldQueue $job): void
    {
        $this->worker()->setCache($this->app->make(Repository::class));
        $released = null;
        $queued = $this->queued($job, 1);
        do {
            try {
                $this->process($queued);
            } catch (Throwable $e) {
                $released = $e;
            }
            if ($queued->hasFailed() || ! $queued->isReleased()) {
                return;
            }
            $queued = $this->delivered($queued->getRawBody(), $queued->attempts() + 1);
        } while ($queued->attempts() <= 10);

        throw new LogicException('The job never ended', previous: $released);
    }

    /**
     * @return list<ShouldQueue>
     */
    private function waitingJobs(): array
    {
        $jobs = [];
        foreach (Queue::pushedJobs() as $pushed) {
            foreach ($pushed as ['job' => $job]) {
                if ($job instanceof ShouldQueue && ! isset($this->ranJobs[\spl_object_id($job)])) {
                    $jobs[] = $job;
                }
            }
        }

        return $jobs;
    }

    /**
     * The minute-by-minute sweep, with what it queues.
     */
    private function sweep(): void
    {
        $this->work(new ReconcileRefundsJob());
        $this->runJobs();
    }

    private function sweepAfterMinutes(int $minutes): void
    {
        $this->travel($minutes)->minutes();
        $this->sweep();
    }

    private function state(int $id = self::REFUND): string
    {
        return (string) DB::table('shopwired.staff_refunds')->where('linnworks_refund_id', $id)->value('state');
    }

    /**
     * @return list<string> the steps listed as failed
     */
    private function failedSteps(): array
    {
        return DB::table('shopwired.failed_refunds')->orderBy('created_at')->pluck('step')->all();
    }

    private function failedRefundId(): string
    {
        return (string) DB::table('shopwired.failed_refunds')->sole()->id;
    }

    /**
     * @return list<string> each later step queued, in order
     */
    private function queuedSteps(): array
    {
        return \array_values(Queue::pushed(ProcessRefundStepJob::class)->map(static fn(ProcessRefundStepJob $job): string => $job->step->value)->all());
    }
}
