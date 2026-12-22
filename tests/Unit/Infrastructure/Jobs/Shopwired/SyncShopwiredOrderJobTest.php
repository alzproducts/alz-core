<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Jobs\Shopwired;

use App\Application\Contracts\Shopwired\OrderClientInterface;
use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Domain\Catalog\Order\Enums\PreOrderStatus;
use App\Domain\Catalog\Order\ValueObjects\Order;
use App\Domain\Catalog\Order\ValueObjects\OrderAddress;
use App\Domain\Catalog\Order\ValueObjects\OrderCustomer;
use App\Domain\Catalog\Order\ValueObjects\OrderStatus;
use App\Domain\Catalog\Order\ValueObjects\OrderStatusType;
use App\Domain\Catalog\Order\ValueObjects\PaymentMethod;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Jobs\Shopwired\AbstractSyncShopwiredEntityJob;
use App\Infrastructure\Jobs\Shopwired\SyncShopwiredOrderJob;
use App\Infrastructure\Shopwired\Dispatchers\QueuedShopwiredSyncDispatcher;
use Closure;
use DateTimeImmutable;
use Illuminate\Queue\CallQueuedHandler;
use Illuminate\Queue\Jobs\FakeJob;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(AbstractSyncShopwiredEntityJob::class)]
#[CoversClass(SyncShopwiredOrderJob::class)]
final class SyncShopwiredOrderJobTest extends TestCase
{
    private const int ORDER_ID = 11479559;

    private OrderRepositoryInterface&MockInterface $repository;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // intentional: the unique lock is under test, so it lives in this process, out of reach of parallel workers.
        \config(['cache.default' => 'array']);
        Queue::fake();

        $this->repository = Mockery::mock(OrderRepositoryInterface::class);
        $this->app->instance(OrderRepositoryInterface::class, $this->repository);
    }

    #[Test]
    public function order_sync_dispatched_during_a_running_sync_is_queued(): void
    {
        $this->dispatchOrderSync();
        $this->onOrderFetch(function (): void {
            $this->dispatchOrderSync();
        });
        $this->repository->expects('save')->once();

        $this->work($this->queuedJob(0));

        self::assertCount(2, Queue::pushed(SyncShopwiredOrderJob::class));
    }

    #[Test]
    public function order_sync_dispatched_while_queued_is_deduplicated(): void
    {
        $this->dispatchOrderSync();
        $this->dispatchOrderSync();

        self::assertCount(1, Queue::pushed(SyncShopwiredOrderJob::class));
    }

    #[Test]
    public function order_sync_queued_during_a_running_sync_takes_its_snapshot_after_that_sync_saves(): void
    {
        $steps = [];
        $attemptDuringRun = null;

        $this->dispatchOrderSync();
        $this->onOrderFetch(function () use (&$steps, &$attemptDuringRun): void {
            $steps[] = 'fetch';

            if ($attemptDuringRun === null) {
                $this->dispatchOrderSync();
                $attemptDuringRun = $this->work($this->queuedJob(1));
            }
        });
        $this->repository->allows('save')->andReturnUsing(static function () use (&$steps): void {
            $steps[] = 'save';
        });

        $this->work($this->queuedJob(0));
        $this->work($this->queuedJob(1));

        self::assertTrue($attemptDuringRun?->isReleased());
        self::assertSame(['fetch', 'save', 'fetch', 'save'], $steps);
    }

    private function dispatchOrderSync(): void
    {
        new QueuedShopwiredSyncDispatcher()->dispatchOrderSync(IntId::from(self::ORDER_ID));
    }

    private function queuedJob(int $position): SyncShopwiredOrderJob
    {
        $job = Queue::pushed(SyncShopwiredOrderJob::class)->get($position);
        self::assertInstanceOf(SyncShopwiredOrderJob::class, $job);

        return $job;
    }

    private function work(SyncShopwiredOrderJob $job): FakeJob
    {
        $queueJob = new FakeJob();
        $this->app->make(CallQueuedHandler::class)->call($queueJob, ['command' => \serialize($job)]);

        return $queueJob;
    }

    /** @param Closure(): void $during */
    private function onOrderFetch(Closure $during): void
    {
        $order = $this->order();
        $client = Mockery::mock(OrderClientInterface::class);
        $client->allows('getOrderById')->with(self::ORDER_ID)->andReturnUsing(static function () use ($during, $order): Order {
            $during();

            return $order;
        });
        $this->app->instance(OrderClientInterface::class, $client);
    }

    private function order(): Order
    {
        $address = new OrderAddress(
            name: 'Test',
            emailAddress: 'test@example.com',
            telephone: '01234567890',
            companyName: '',
            addressLine1: '123 Test St',
            addressLine2: '',
            addressLine3: null,
            city: 'London',
            province: '',
            state: null,
            postcode: 'SW1A 1AA',
            country: 'UK',
            countryId: 1,
        );

        return new Order(
            id: self::ORDER_ID,
            reference: 10001,
            orderPlacedAt: new DateTimeImmutable(),
            totalGross: 100.0,
            subTotalNet: 90.0,
            shippingTotalNet: 10.0,
            originalShippingTotalNet: 10.0,
            paymentMethod: PaymentMethod::Card,
            comments: '',
            marketing: false,
            hasVatRelief: false,
            isArchived: false,
            isAnonymized: false,
            lineItemVatCalculation: false,
            status: new OrderStatus(1, OrderStatusType::Completed, 'paid', 0),
            customer: new OrderCustomer(1, 1, null, []),
            shipping: null,
            billingAddress: $address,
            shippingAddress: $address,
            preOrderStatus: PreOrderStatus::None,
        );
    }
}
