<?php

declare(strict_types=1);

namespace App\Application\AdSpend\UseCases;

use App\Application\AdSpend\Services\ProductSpendClientResolverService;
use App\Application\Contracts\AdSpend\AdProductDailySpendRepositoryInterface;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\DateRange;
use Psr\Log\LoggerInterface;

/**
 * Stores the platform's product spend rows for the range unchanged, replacing what was stored for it.
 */
final readonly class SyncAdProductDailySpendUseCase
{
    public function __construct(
        private ProductSpendClientResolverService $clients,
        private AdProductDailySpendRepositoryInterface $repository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function execute(AdPlatform $platform, DateRange $range): void
    {
        $context = [
            'platform' => $platform->value,
            'from' => $range->from->format('Y-m-d'),
            'to' => $range->to->format('Y-m-d'),
        ];

        $this->logger->info('Starting ad product daily spend sync', $context);

        $rows = $this->clients->clientFor($platform)->getProductDailySpend($range);
        $this->repository->replaceRange($platform, $range, $rows);

        $this->logger->info('Ad product daily spend sync completed', [...$context, 'rows' => \count($rows)]);
    }
}
