<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\Services;

use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Application\Contracts\Shopwired\OrderWebhookEventResolverInterface;
use App\Application\Contracts\Shopwired\OrderWebhookParserInterface;
use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use App\Application\Shopwired\DTOs\RawWebhookPayloadDTO;
use App\Application\Shopwired\DTOs\WebhookContextDTO;
use App\Application\Shopwired\DTOs\WebhookOrderRefundResultDTO;
use App\Application\Shopwired\Enums\WebhookTopic;
use App\Application\Shopwired\Services\HandleOrderWebhookService;
use App\Application\Shopwired\UseCases\Webhooks\CreateOrderRefundUseCase;
use App\Application\Shopwired\UseCases\Webhooks\DeleteOrderRefundUseCase;
use App\Application\Shopwired\UseCases\Webhooks\DeleteOrderUseCase;
use App\Application\Shopwired\UseCases\Webhooks\SyncOrderUseCase;
use App\Application\Shopwired\UseCases\Webhooks\UpdateOrderStatusUseCase;
use App\Domain\Catalog\Order\Enums\OrderWebhookIntent;
use App\Domain\Catalog\Order\Enums\PreOrderStatus;
use App\Domain\Catalog\Order\ValueObjects\Order;
use App\Domain\Catalog\Order\ValueObjects\OrderAddress;
use App\Domain\Catalog\Order\ValueObjects\OrderCustomer;
use App\Domain\Catalog\Order\ValueObjects\OrderRefund;
use App\Domain\Catalog\Order\ValueObjects\OrderStatus;
use App\Domain\Catalog\Order\ValueObjects\OrderStatusType;
use App\Domain\Catalog\Order\ValueObjects\PaymentMethod;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Data\InvalidEnumValueException;
use App\Domain\Notifications\Events\ManagerAlertEvent;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Shopwired\Parsers\ShopwiredOrderWebhookParser;
use DateTimeImmutable;
use Illuminate\Contracts\Events\Dispatcher;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\Fixtures\Shopwired\OrderRefundDeletedEnvelope;
use Tests\TestCase;

#[CoversClass(HandleOrderWebhookService::class)]
final class HandleOrderWebhookServiceTest extends TestCase
{
    private const int WEBHOOK_ID = 4242;

    private const int ORDER_ID = 987654;

    private const array DATA = ['object' => ['id' => self::ORDER_ID]];

    private SyncOrderUseCase&MockInterface $syncOrder;

    private UpdateOrderStatusUseCase&MockInterface $updateStatus;

    private CreateOrderRefundUseCase&MockInterface $createRefund;

    private DeleteOrderRefundUseCase&MockInterface $deleteRefund;

    private DeleteOrderUseCase&MockInterface $deleteOrder;

    private OrderWebhookParserInterface&MockInterface $parser;

    private OrderWebhookEventResolverInterface&MockInterface $resolver;

    private LoggerInterface&MockInterface $logger;

    private HandleOrderWebhookService $service;

    private DateTimeImmutable $eventTime;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->syncOrder = Mockery::mock(SyncOrderUseCase::class);
        $this->updateStatus = Mockery::mock(UpdateOrderStatusUseCase::class);
        $this->createRefund = Mockery::mock(CreateOrderRefundUseCase::class);
        $this->deleteRefund = Mockery::mock(DeleteOrderRefundUseCase::class);
        $this->deleteOrder = Mockery::mock(DeleteOrderUseCase::class);
        $this->parser = Mockery::mock(OrderWebhookParserInterface::class);
        $this->resolver = Mockery::mock(OrderWebhookEventResolverInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class);
        $this->eventTime = new DateTimeImmutable('2026-12-01T10:00:00+00:00');

        $this->service = new HandleOrderWebhookService(
            $this->syncOrder,
            $this->updateStatus,
            $this->createRefund,
            $this->deleteRefund,
            $this->deleteOrder,
            $this->parser,
            $this->resolver,
            $this->logger,
        );
    }

    #[Test]
    public function sync_intent_parses_the_order_and_syncs_it_with_the_webhook_context(): void
    {
        $this->resolves(WebhookTopic::OrderUpdated, OrderWebhookIntent::Sync);
        $order = self::order();
        $this->parser->expects('parseOrder')->with(self::DATA)->andReturn($order);
        $this->syncOrder->expects('execute')->with(
            Mockery::on(fn(WebhookContextDTO $context): bool => $this->isContext($context, WebhookTopic::OrderUpdated)),
            $order,
        );

        $this->service->execute($this->payload(WebhookTopic::OrderUpdated));
    }

    #[Test]
    public function sync_intent_skips_an_incomplete_order_for_the_batch_sync(): void
    {
        $this->resolves(WebhookTopic::OrderCreated, OrderWebhookIntent::Sync);
        $this->parser->expects('parseOrder')->with(self::DATA)->andReturnNull();
        $this->syncOrder->shouldNotReceive('execute');
        $this->logger->expects('info')->with(
            'Skipping incomplete order webhook (batch sync will handle)',
            ['order_id' => self::ORDER_ID],
        );

        $this->service->execute($this->payload(WebhookTopic::OrderCreated));
    }

    #[Test]
    public function status_changed_intent_updates_the_parsed_status(): void
    {
        $this->resolves(WebhookTopic::OrderStatusChanged, OrderWebhookIntent::StatusChanged);
        $status = new OrderStatus(3, OrderStatusType::Completed, 'paid', 0);
        $this->parser->expects('parseOrderStatus')->with(self::DATA)->andReturn($status);
        $this->updateStatus->expects('execute')->with(
            Mockery::on(fn(WebhookContextDTO $context): bool => $this->isContext($context, WebhookTopic::OrderStatusChanged)),
            Mockery::on(static fn(IntId $id): bool => $id->value === self::ORDER_ID),
            $status,
        );

        $this->service->execute($this->payload(WebhookTopic::OrderStatusChanged));
    }

    #[Test]
    public function refund_created_intent_uses_the_order_id_parsed_from_the_refund(): void
    {
        $this->resolves(WebhookTopic::OrderRefundCreated, OrderWebhookIntent::RefundCreated);
        $refund = new OrderRefund(55, 'Damaged', 12.5, $this->eventTime);
        $refundOrderId = IntId::from(111);
        $this->parser->expects('parseOrderRefund')->with(self::DATA)
            ->andReturn(new WebhookOrderRefundResultDTO($refundOrderId, $refund));
        $this->createRefund->expects('execute')->with($this->eventTime, self::WEBHOOK_ID, $refundOrderId, $refund);

        $this->service->execute($this->payload(WebhookTopic::OrderRefundCreated));
    }

    #[Test]
    public function refund_deleted_intent_deletes_the_parsed_refund_on_the_subject_order(): void
    {
        $this->resolves(WebhookTopic::OrderRefundDeleted, OrderWebhookIntent::RefundDeleted);
        $refundId = IntId::from(55);
        $this->parser->expects('parseRefundExternalId')->with(self::DATA)->andReturn($refundId);
        $this->deleteRefund->expects('execute')->with(
            self::WEBHOOK_ID,
            Mockery::on(static fn(IntId $id): bool => $id->value === self::ORDER_ID),
            $refundId,
        );

        $this->service->execute($this->payload(WebhookTopic::OrderRefundDeleted));
    }

    #[Test]
    public function refund_deleted_envelope_deletes_the_refund_on_the_order_named_in_its_body(): void
    {
        $this->resolves(WebhookTopic::OrderRefundDeleted, OrderWebhookIntent::RefundDeleted);
        $this->deleteRefund->expects('execute')->with(
            OrderRefundDeletedEnvelope::WEBHOOK_ID,
            Mockery::on(static fn(IntId $id): bool => $id->value === OrderRefundDeletedEnvelope::ORDER_ID),
            Mockery::on(static fn(IntId $id): bool => $id->value === OrderRefundDeletedEnvelope::REFUND_ID),
        );

        $this->serviceWithRealParser($this->deleteRefund)->execute(self::refundDeletedPayload());
    }

    #[Test]
    public function refund_deleted_envelope_removes_the_stored_refund_and_queues_the_order_sync(): void
    {
        $this->resolves(WebhookTopic::OrderRefundDeleted, OrderWebhookIntent::RefundDeleted);
        $storedRefunds = [[OrderRefundDeletedEnvelope::ORDER_ID, OrderRefundDeletedEnvelope::REFUND_ID]];
        $repository = Mockery::mock(OrderRepositoryInterface::class);
        $repository->allows('deleteRefund')->andReturnUsing(
            static function (IntId $orderId, IntId $refundId) use (&$storedRefunds): void {
                $remaining = \array_values(\array_filter(
                    $storedRefunds,
                    static fn(array $row): bool => $row !== [$orderId->value, $refundId->value],
                ));

                if (\count($remaining) === \count($storedRefunds)) {
                    throw new RecordNotFoundException('OrderRefund', $refundId->value);
                }

                $storedRefunds = $remaining;
            },
        );
        $syncDispatcher = Mockery::mock(ShopwiredSyncDispatcherInterface::class);
        $syncDispatcher->expects('dispatchOrderSync')
            ->with(Mockery::on(static fn(IntId $id): bool => $id->value === OrderRefundDeletedEnvelope::ORDER_ID));
        $events = Mockery::mock(Dispatcher::class);
        $events->expects('dispatch')->with(Mockery::type(ManagerAlertEvent::class));
        $this->logger->allows('info');

        $this->serviceWithRealParser(
            new DeleteOrderRefundUseCase($repository, $syncDispatcher, $this->logger, $events),
        )->execute(self::refundDeletedPayload());

        self::assertSame([], $storedRefunds);
    }

    #[Test]
    public function deleted_intent_deletes_the_subject_order_without_parsing(): void
    {
        $this->resolves(WebhookTopic::OrderDeleted, OrderWebhookIntent::Deleted);
        $this->parser->shouldNotReceive('parseOrder');
        $this->deleteOrder->expects('execute')->with(
            self::WEBHOOK_ID,
            Mockery::on(static fn(IntId $id): bool => $id->value === self::ORDER_ID),
        );

        $this->service->execute($this->payload(WebhookTopic::OrderDeleted));
    }

    #[Test]
    public function rejects_a_topic_outside_the_webhook_topic_enum(): void
    {
        $this->resolver->expects('resolve')->with('order.unknown')->andReturn(OrderWebhookIntent::Sync);
        $this->parser->shouldNotReceive('parseOrder');
        $this->syncOrder->shouldNotReceive('execute');

        $this->expectException(InvalidEnumValueException::class);

        $this->service->execute(new RawWebhookPayloadDTO($this->eventTime, self::WEBHOOK_ID, 'order.unknown', self::ORDER_ID, self::DATA));
    }

    private function resolves(WebhookTopic $topic, OrderWebhookIntent $intent): void
    {
        $this->resolver->expects('resolve')->with($topic->value)->andReturn($intent);
    }

    private function serviceWithRealParser(DeleteOrderRefundUseCase $deleteRefund): HandleOrderWebhookService
    {
        return new HandleOrderWebhookService(
            $this->syncOrder,
            $this->updateStatus,
            $this->createRefund,
            $deleteRefund,
            $this->deleteOrder,
            new ShopwiredOrderWebhookParser(),
            $this->resolver,
            $this->logger,
        );
    }

    private static function refundDeletedPayload(): RawWebhookPayloadDTO
    {
        $envelope = OrderRefundDeletedEnvelope::envelope();

        return new RawWebhookPayloadDTO(
            eventTime: new DateTimeImmutable($envelope['timestamp']),
            webhookId: $envelope['event']['id'],
            topic: $envelope['event']['topic'],
            subjectId: $envelope['event']['subjectId'],
            data: $envelope['event']['data'],
        );
    }

    private function payload(WebhookTopic $topic): RawWebhookPayloadDTO
    {
        return new RawWebhookPayloadDTO($this->eventTime, self::WEBHOOK_ID, $topic->value, self::ORDER_ID, self::DATA);
    }

    private function isContext(WebhookContextDTO $context, WebhookTopic $topic): bool
    {
        return $context->eventTime === $this->eventTime
            && $context->webhookId === self::WEBHOOK_ID
            && $context->topic === $topic;
    }

    private static function order(): Order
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
            orderPlacedAt: new DateTimeImmutable('2026-12-01T09:00:00+00:00'),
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
