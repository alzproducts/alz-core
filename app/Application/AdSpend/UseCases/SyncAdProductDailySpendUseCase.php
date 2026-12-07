<?php

declare(strict_types=1);

namespace App\Application\AdSpend\UseCases;

use App\Application\AdSpend\Services\ProductSpendClientResolverService;
use App\Application\Contracts\AdSpend\AdProductDailySpendRepositoryInterface;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\DateRange;
use Psr\Log\LoggerInterface;

/**
 * Stores the platform's product spend rows for the range unchanged, replacing what was stored for it one fetch window at a time.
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
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    public function execute(AdPlatform $platform, DateRange $range): void
    {
        $this->logger->info('Starting ad product daily spend sync', self::logContext($platform, $range));

        $client = $this->clients->clientFor($platform);
        $rowCount = 0;

        foreach ($range->chunk($client->fetchWindowDays()) as $window) {
            $rows = $client->getProductDailySpend($window);
            $this->repository->replaceRange($platform, $window, $rows);
            $rowCount += \count($rows);
        }

        $this->logger->info(
            'Ad product daily spend sync completed',
            [...self::logContext($platform, $range), 'rows' => $rowCount],
        );
    }

    /**
     * @return array<string, string>
     */
    private static function logContext(AdPlatform $platform, DateRange $range): array
    {
        return [
            'platform' => $platform->value,
            'from' => $range->from->format('Y-m-d'),
            'to' => $range->to->format('Y-m-d'),
        ];
    }
}
