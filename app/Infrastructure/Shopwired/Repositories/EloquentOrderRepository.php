<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Repositories;

use App\Application\Contracts\DatabaseGatewayInterface;
use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Application\Shopwired\Enums\OrderQueryMode;
use App\Domain\Catalog\Order\ValueObjects\Order;
use App\Domain\Catalog\Order\ValueObjects\OrderAdminComment;
use App\Domain\Catalog\Order\ValueObjects\OrderDiscount;
use App\Domain\Catalog\Order\ValueObjects\OrderProduct;
use App\Domain\Catalog\Order\ValueObjects\OrderRefund;
use App\Domain\Catalog\Order\ValueObjects\OrderStatus;
use App\Domain\Customer\ValueObjects\CustomerKeyIdentity;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Customer\CustomerKeyHasher;
use App\Infrastructure\Persistence\EloquentGateway;
use App\Infrastructure\Repositories\AbstractEloquentRepository;
use App\Infrastructure\Shopwired\Mappers\OrderModelMapper;
use App\Infrastructure\Shopwired\Mappers\StatusTypeToLifecycleMapper;
use App\Infrastructure\Shopwired\Models\OrderAdminCommentModel;
use App\Infrastructure\Shopwired\Models\OrderDiscountModel;
use App\Infrastructure\Shopwired\Models\OrderModel;
use App\Infrastructure\Shopwired\Models\OrderProductModel;
use App\Infrastructure\Shopwired\Models\OrderRefundModel;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Override;

/**
 * @extends AbstractEloquentRepository<Order>
 */
final class EloquentOrderRepository extends AbstractEloquentRepository implements OrderRepositoryInterface
{
    /** @var class-string<OrderModel> */
    private const string MODEL_CLASS = OrderModel::class;

    /** @var list<string> */
    private const array EAGER_LOAD_RELATIONS = ['products', 'discounts', 'refunds', 'adminComments'];

    private const string DEDUPLICATED_VIEW = 'shopwired.orders_deduplicated';

    public function __construct(
        DatabaseGatewayInterface $gateway,
        EloquentGateway $eloquentGateway,
        private readonly CustomerKeyHasher $customerKeyHasher,
    ) {
        parent::__construct($gateway, $eloquentGateway);
    }

    /**
     * {@inheritDoc}
     *
     * @param Order $entity
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function save(object $entity): void
    {
        /** @var Order $entity */
        // intentional: a full API sync requests every section, so an omitted one is empty
        $this->performSave($entity, keepOmittedSections: false);
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function saveFromWebhook(Order $order): void
    {
        $this->performSave($order, keepOmittedSections: true);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function performSave(Order $order, bool $keepOmittedSections): void
    {
        $this->eloquentGateway->transact(function () use ($order, $keepOmittedSections): void {
            $this->eloquentGateway->upsertOne(
                modelClass: self::MODEL_CLASS,
                attributes: $this->entityToAttributes($order),
                uniqueBy: $this->getUpsertKeys(),
            );

            /** @var string $orderUuid */
            $orderUuid = self::MODEL_CLASS::query()
                ->where('external_id', $order->id)
                ->value('id');

            $this->syncSections($orderUuid, $order, $keepOmittedSections);
        }, attempts: 3);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function syncSections(string $orderUuid, Order $order, bool $keepOmittedSections): void
    {
        if ($order->products !== null || ! $keepOmittedSections) {
            $this->syncProducts($orderUuid, $order);
        }

        if ($order->discounts !== null || ! $keepOmittedSections) {
            $this->syncDiscounts($orderUuid, $order);
        }

        if ($order->refunds !== null || ! $keepOmittedSections) {
            $this->syncRefunds($orderUuid, $order);
        }

        if ($order->adminComments !== null || ! $keepOmittedSections) {
            $this->syncAdminComments($orderUuid, $order);
        }
    }

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function getByReference(int $reference): Order
    {
        return $this->eloquentGateway->query(function () use ($reference): Order {
            $selected = self::MODEL_CLASS::query()
                ->from(self::DEDUPLICATED_VIEW)
                ->where('reference', $reference)
                ->with(self::EAGER_LOAD_RELATIONS)
                ->first();

            if ($selected === null) {
                throw new RecordNotFoundException($this->getEntityTypeName(), $reference);
            }

            return OrderModelMapper::fromModelWithRelations($selected);
        });
    }

    /**
     * {@inheritDoc}
     *
     * @return list<Order>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function getOrdersInDateRange(DateTimeImmutable $from, DateTimeImmutable $to, OrderQueryMode $mode): array
    {
        return $this->eloquentGateway->query(static function () use ($from, $to, $mode): array {
            $base = self::MODEL_CLASS::query()
                ->whereBetween('order_placed_at', [$from, $to])
                ->with(self::EAGER_LOAD_RELATIONS)
                ->orderBy('order_placed_at');

            $query = match ($mode) {
                OrderQueryMode::WithoutTestOrdersOrDuplicateReferences => self::applyBusinessFilters($base),
                OrderQueryMode::Raw => $base,
            };

            return \array_values(
                $query->get()
                    ->map(static fn(OrderModel $model): Order => OrderModelMapper::fromModelWithRelations($model))
                    ->all(),
            );
        });
    }

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function updateStatus(IntId $externalId, OrderStatus $status): void
    {
        $affected = $this->eloquentGateway->updateWhere(
            modelClass: self::MODEL_CLASS,
            column: 'external_id',
            value: $externalId->value,
            data: [
                'status_id' => $status->id,
                'status_name' => $status->name->value,
                'status_type' => $status->type,
                'status_sort_order' => $status->sortOrder,
                'lifecycle_status' => StatusTypeToLifecycleMapper::toLifecycle($status->name)->value,
            ],
        );

        if ($affected === 0) {
            throw new RecordNotFoundException($this->getEntityTypeName(), $externalId->value);
        }
    }

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function addRefund(IntId $orderExternalId, OrderRefund $refund): void
    {
        $this->eloquentGateway->query(function () use ($orderExternalId, $refund): void {
            /** @var string|null $orderUuid */
            $orderUuid = self::MODEL_CLASS::query()
                ->where('external_id', $orderExternalId->value)
                ->value('id');

            if ($orderUuid === null) {
                throw new RecordNotFoundException($this->getEntityTypeName(), $orderExternalId->value);
            }

            $this->eloquentGateway->upsertOne(
                modelClass: OrderRefundModel::class,
                attributes: [
                    'order_id' => $orderUuid,
                    'order_external_id' => $orderExternalId->value,
                    ...OrderRefundModel::fromDomainAttributes($refund),
                ],
                uniqueBy: ['order_external_id', 'external_id'],
            );
        });
    }

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function deleteRefund(IntId $orderExternalId, IntId $refundExternalId): void
    {
        $this->eloquentGateway->query(static function () use ($orderExternalId, $refundExternalId): void {
            /** @var int */
            $deleted = OrderRefundModel::query()
                ->where('order_external_id', $orderExternalId->value)
                ->where('external_id', $refundExternalId->value)
                ->delete();

            if ($deleted === 0) {
                throw new RecordNotFoundException('OrderRefund', $refundExternalId->value);
            }
        });
    }

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function deleteByExternalId(IntId $externalId): void
    {
        $deleted = $this->eloquentGateway->deleteWhere(
            modelClass: self::MODEL_CLASS,
            column: 'external_id',
            value: $externalId->value,
        );

        if ($deleted === 0) {
            throw new RecordNotFoundException($this->getEntityTypeName(), $externalId->value);
        }
    }

    protected function getModelClass(): string
    {
        return self::MODEL_CLASS;
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    protected function getEagerLoadRelations(): array
    {
        return self::EAGER_LOAD_RELATIONS;
    }

    protected function getEntityIdentifier(object $entity): int
    {
        /** @var Order $entity */
        return $entity->id;
    }

    /**
     * {@inheritDoc}
     *
     * @param Order $entity
     */
    protected function entityToAttributes(object $entity): array
    {
        return [
            'external_id' => $entity->id,
            ...OrderModelMapper::toModelAttributes($entity),
            'customer_key' => $this->customerKey($entity),
        ];
    }

    private function customerKey(Order $order): ?string
    {
        if ($order->isAnonymized) {
            return null;
        }

        return $this->customerKeyHasher->keyFor(new CustomerKeyIdentity(
            billingEmail: $order->billingAddress->emailAddress,
            deliveryEmail: $order->shippingAddress->emailAddress,
            deliveryPostcode: $order->shippingAddress->postcode,
            deliveryName: $order->shippingAddress->name,
            deliveryCompany: $order->shippingAddress->companyName,
        ));
    }

    /**
     * {@inheritDoc}
     */
    protected function getUpsertKeys(): array
    {
        return ['external_id'];
    }

    /**
     * @param Builder<OrderModel> $query
     *
     * @return Builder<OrderModel>
     */
    private static function applyBusinessFilters(Builder $query): Builder
    {
        $query->from(self::DEDUPLICATED_VIEW);

        /** @var list<string> $excludedEmails */
        $excludedEmails = \config('shopwired.excluded_customer_emails', []);

        if ($excludedEmails !== []) {
            $query->whereNotIn('billing_email', $excludedEmails);
        }

        return $query;
    }

    /**
     * Products have no stable unique line item ID - ShopWired's external_id is the
     * PRODUCT ID, not a line item identifier. Multiple line items can share the same
     * external_id when ordering product variations (e.g., "Magiplug - Basin" +
     * "Magiplug - Kitchen Sink" both use the Magiplug product ID).
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function syncProducts(string $orderUuid, Order $order): void
    {
        $this->eloquentGateway->deleteWhere(
            modelClass: OrderProductModel::class,
            column: 'order_external_id',
            value: $order->id,
        );

        if ($order->products !== null && $order->products !== []) {
            /** @var list<array<string, mixed>> $rows */
            $rows = \array_values(\array_map(
                static fn(OrderProduct $p): array => [
                    'order_id' => $orderUuid,
                    'order_external_id' => $p->orderExternalId,
                    'external_id' => $p->productId,
                    ...OrderProductModel::fromDomainAttributes($p),
                ],
                $order->products,
            ));

            $this->eloquentGateway->insertMany(
                modelClass: OrderProductModel::class,
                rows: $rows,
            );
        }
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function syncDiscounts(string $orderUuid, Order $order): void
    {
        $this->eloquentGateway->deleteWhere(
            modelClass: OrderDiscountModel::class,
            column: 'order_external_id',
            value: $order->id,
        );

        if ($order->discounts !== null && $order->discounts !== []) {
            /** @var list<array<string, mixed>> $rows */
            $rows = \array_values(\array_map(
                static fn(OrderDiscount $discount): array => [
                    'order_id' => $orderUuid,
                    'order_external_id' => $order->id,
                    ...OrderDiscountModel::fromDomainAttributes($discount),
                ],
                $order->discounts,
            ));

            $this->eloquentGateway->insertMany(
                modelClass: OrderDiscountModel::class,
                rows: $rows,
            );
        }
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function syncRefunds(string $orderUuid, Order $order): void
    {
        $this->eloquentGateway->deleteWhere(
            modelClass: OrderRefundModel::class,
            column: 'order_external_id',
            value: $order->id,
        );

        if ($order->refunds !== null && $order->refunds !== []) {
            /** @var list<array<string, mixed>> $rows */
            $rows = \array_values(\array_map(
                static fn(OrderRefund $refund): array => [
                    'order_id' => $orderUuid,
                    'order_external_id' => $order->id,
                    ...OrderRefundModel::fromDomainAttributes($refund),
                ],
                $order->refunds,
            ));

            $this->eloquentGateway->insertMany(
                modelClass: OrderRefundModel::class,
                rows: $rows,
            );
        }
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function syncAdminComments(string $orderUuid, Order $order): void
    {
        $this->eloquentGateway->deleteWhere(
            modelClass: OrderAdminCommentModel::class,
            column: 'order_external_id',
            value: $order->id,
        );

        if ($order->adminComments !== null && $order->adminComments !== []) {
            /** @var list<array<string, mixed>> $rows */
            $rows = \array_values(\array_map(
                static fn(OrderAdminComment $comment): array => [
                    'order_id' => $orderUuid,
                    'order_external_id' => $order->id,
                    ...OrderAdminCommentModel::fromDomainAttributes($comment),
                ],
                $order->adminComments,
            ));

            $this->eloquentGateway->insertMany(
                modelClass: OrderAdminCommentModel::class,
                rows: $rows,
            );
        }
    }
}
