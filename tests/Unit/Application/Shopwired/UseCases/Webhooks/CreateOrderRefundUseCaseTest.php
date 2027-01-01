<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\UseCases\Webhooks;

use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use App\Application\OrderRefund\UseCases\ConfirmRefundFromShopwiredUseCase;
use App\Application\Shopwired\UseCases\Webhooks\CreateOrderRefundUseCase;
use App\Domain\Catalog\Order\ValueObjects\OrderRefund;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Tests\TestCase;

#[CoversClass(CreateOrderRefundUseCase::class)]
#[Group('bypass-finals')]
final class CreateOrderRefundUseCaseTest extends TestCase
{
    private const int STALENESS_HOURS = 24;

    private OrderRepositoryInterface&MockInterface $orders;

    private ShopwiredSyncDispatcherInterface&MockInterface $dispatcher;

    private ConfirmRefundFromShopwiredUseCase&MockInterface $confirmRefund;

    private IntId $orderId;

    private OrderRefund $refund;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->orders = Mockery::mock(OrderRepositoryInterface::class);
        $this->dispatcher = Mockery::mock(ShopwiredSyncDispatcherInterface::class);
        $this->confirmRefund = Mockery::mock(ConfirmRefundFromShopwiredUseCase::class);
        $this->orderId = IntId::from(111);
        $this->refund = new OrderRefund(55, 'Damaged', 12.5, new DateTimeImmutable('2026-12-01T10:00:00+00:00'));
    }

    #[Test]
    public function a_refund_inside_the_staleness_window_is_stored_and_its_order_synced(): void
    {
        $this->confirmRefund->expects('execute')->with($this->orderId, $this->refund);
        $this->orders->expects('addRefund')->with($this->orderId, $this->refund);
        $this->dispatcher->expects('dispatchOrderSync')->with($this->orderId);

        $this->receive('-23 hours');
    }

    #[Test]
    public function a_stale_refund_is_neither_stored_nor_synced(): void
    {
        $this->confirmRefund->shouldNotReceive('execute');
        $this->orders->shouldNotReceive('addRefund');
        $this->dispatcher->shouldNotReceive('dispatchOrderSync');

        $this->receive('-24 hours -10 seconds');
    }

    #[Test]
    public function a_refund_already_stored_is_discarded_without_a_second_order_sync(): void
    {
        $this->confirmRefund->expects('execute')->with($this->orderId, $this->refund);
        $this->orders->expects('addRefund')->andThrow(new DuplicateRecordException('order_refunds', 'order_refunds_unique'));
        $this->dispatcher->shouldNotReceive('dispatchOrderSync');

        $this->receive('now');
    }

    #[Test]
    public function a_refund_for_an_order_not_stored_locally_is_reported_not_swallowed(): void
    {
        $this->confirmRefund->expects('execute')->with($this->orderId, $this->refund);
        $this->orders->expects('addRefund')->andThrow(new RecordNotFoundException('Order', 111));
        $this->dispatcher->shouldNotReceive('dispatchOrderSync');

        $this->expectException(RecordNotFoundException::class);

        $this->receive('now');
    }

    private function receive(string $eventTime): void
    {
        new CreateOrderRefundUseCase($this->orders, $this->dispatcher, $this->confirmRefund, new NullLogger(), self::STALENESS_HOURS)
            ->execute(new DateTimeImmutable($eventTime), 7373, $this->orderId, $this->refund);
    }
}
