<?php

declare(strict_types=1);

namespace App\Infrastructure\Operations\Repositories;

use App\Application\Contracts\Operations\PricePeriodRepositoryInterface;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Operations\ValueObjects\PriceSnapshot;
use App\Infrastructure\Database\DatabaseGateway;
use App\Infrastructure\Operations\Models\PricePeriodModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final readonly class EloquentPricePeriodRepository implements PricePeriodRepositoryInterface
{
    private const string LOCK_KEY_PREFIX = 'operations.price_periods:';

    public function __construct(
        private DatabaseGateway $gateway,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseExceptionInterface
     */
    public function recordPriceChange(PriceSnapshot $snapshot): void
    {
        $this->gateway->transact(function () use ($snapshot): void {
            $this->lockSku($snapshot->sku);
            $changedAt = CarbonImmutable::instance($snapshot->changedAt);

            $nextChange = PricePeriodModel::query()
                ->where('sku', $snapshot->sku->value)
                ->where('effective_from', '>', $changedAt)
                ->orderBy('effective_from')
                ->first();

            PricePeriodModel::query()
                ->where('sku', $snapshot->sku->value)
                ->where('effective_from', '<=', $changedAt)
                ->where(static function (Builder $open) use ($changedAt): void {
                    $open->whereNull('effective_to')->orWhere('effective_to', '>', $changedAt);
                })
                ->update(['effective_to' => $changedAt]);

            PricePeriodModel::fromSnapshot($snapshot, $nextChange?->effective_from)->save();
        });
    }

    /**
     * Until the caller's transaction ends, no other change to the SKU can be recorded, even its first.
     *
     * @throws DatabaseExceptionInterface
     */
    private function lockSku(Sku $sku): void
    {
        $this->gateway->runSql('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [self::LOCK_KEY_PREFIX . $sku->value]);
    }
}
