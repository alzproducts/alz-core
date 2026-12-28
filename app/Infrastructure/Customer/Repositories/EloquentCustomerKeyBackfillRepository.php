<?php

declare(strict_types=1);

namespace App\Infrastructure\Customer\Repositories;

use App\Application\Contracts\Customer\CustomerKeyBackfillRepositoryInterface;
use App\Domain\Customer\ValueObjects\CustomerKeyIdentity;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Infrastructure\Customer\CustomerKeyHasher;
use App\Infrastructure\Linnworks\Models\LinnworksOrderModel;
use App\Infrastructure\Persistence\EloquentGateway;
use App\Infrastructure\Shopwired\Models\OrderModel;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

final readonly class EloquentCustomerKeyBackfillRepository implements CustomerKeyBackfillRepositoryInterface
{
    private const int BATCH_SIZE = 500;

    public function __construct(
        private EloquentGateway $eloquentGateway,
        private CustomerKeyHasher $hasher,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidConfigurationException
     */
    public function fillMissing(): int
    {
        if (! $this->hasher->isConfigured()) {
            throw new InvalidConfigurationException('app.customer_key_secret', 'CUSTOMER_KEY_SECRET must be set before keys can be backfilled');
        }

        return $this->fillShopwiredOrders() + $this->fillLinnworksOrders();
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function fillShopwiredOrders(): int
    {
        return $this->fillInBatches(
            static fn(?string $afterId): Collection => self::nextBatch(OrderModel::query(), $afterId)
                ->where('is_anonymized', false)
                ->get(['id', 'billing_email', 'delivery_email', 'delivery_postcode', 'delivery_name', 'delivery_company']),
            static fn(OrderModel $order): CustomerKeyIdentity => new CustomerKeyIdentity(
                billingEmail: $order->billing_email,
                deliveryEmail: $order->delivery_email,
                deliveryPostcode: $order->delivery_postcode,
                deliveryName: $order->delivery_name,
                deliveryCompany: $order->delivery_company,
            ),
        );
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function fillLinnworksOrders(): int
    {
        return $this->fillInBatches(
            static fn(?string $afterId): Collection => self::nextBatch(LinnworksOrderModel::query(), $afterId)
                ->get(['id', 'bill_email', 'ship_email', 'ship_postcode', 'ship_full_name', 'ship_company']),
            static fn(LinnworksOrderModel $order): CustomerKeyIdentity => new CustomerKeyIdentity(
                billingEmail: $order->bill_email,
                deliveryEmail: $order->ship_email,
                deliveryPostcode: $order->ship_postcode,
                deliveryName: $order->ship_full_name,
                deliveryCompany: $order->ship_company,
            ),
        );
    }

    /**
     * @template TOrder of OrderModel|LinnworksOrderModel
     *
     * @param Closure(?string): Collection<int, TOrder> $batchAfter
     * @param Closure(TOrder): CustomerKeyIdentity      $identity
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function fillInBatches(Closure $batchAfter, Closure $identity): int
    {
        $filled = 0;
        $afterId = null;

        do {
            [$filledInBatch, $afterId] = $this->eloquentGateway->transact(function () use ($batchAfter, $identity, $afterId): array {
                $batch = $batchAfter($afterId);

                return [$this->fillBatch($batch, $identity), $batch->last()?->id];
            }, attempts: 3);
            $filled += $filledInBatch;
        } while ($afterId !== null);

        return $filled;
    }

    /**
     * @template TModel of Model
     *
     * @param Builder<TModel> $orders
     *
     * @return Builder<TModel>
     */
    private static function nextBatch(Builder $orders, ?string $afterId): Builder
    {
        // intentional: the lock stops a concurrent sync anonymising an order between this read and the key's write.
        $orders->whereNull('customer_key')->orderBy('id')->limit(self::BATCH_SIZE)->lockForUpdate();

        return $afterId !== null ? $orders->where('id', '>', $afterId) : $orders;
    }

    /**
     * @template TOrder of OrderModel|LinnworksOrderModel
     *
     * @param Collection<int, TOrder>              $batch
     * @param Closure(TOrder): CustomerKeyIdentity $identity
     */
    private function fillBatch(Collection $batch, Closure $identity): int
    {
        $filled = 0;

        foreach ($batch as $order) {
            $key = $this->hasher->keyFor($identity($order));

            if ($key !== null) {
                // intentional: toBase() leaves updated_at alone, which marks when a sync last changed the order.
                $filled += $order->newQuery()->whereKey($order->id)->toBase()->update(['customer_key' => $key]);
            }
        }

        return $filled;
    }
}
