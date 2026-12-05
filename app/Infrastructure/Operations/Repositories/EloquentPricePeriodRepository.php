<?php

declare(strict_types=1);

namespace App\Infrastructure\Operations\Repositories;

use App\Application\Contracts\Operations\PricePeriodRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Operations\ValueObjects\PriceSnapshot;
use App\Infrastructure\Database\DatabaseGateway;
use App\Infrastructure\Operations\Models\PricePeriodModel;
use Carbon\CarbonImmutable;

final readonly class EloquentPricePeriodRepository implements PricePeriodRepositoryInterface
{
    public function __construct(
        private DatabaseGateway $gateway,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recordPriceChange(PriceSnapshot $snapshot): void
    {
        $now = CarbonImmutable::now();

        $this->gateway->transact(
            static function () use ($snapshot, $now): void {
                PricePeriodModel::query()
                    ->where('sku', $snapshot->sku->value)
                    ->whereNull('effective_to')
                    ->update(['effective_to' => $now]);

                PricePeriodModel::fromSnapshot($snapshot, $now)->save();
            },
        );
    }
}
