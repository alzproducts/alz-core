<?php

declare(strict_types=1);

namespace App\Application\AdSpend\UseCases;

use App\Application\AdSpend\Services\ProductSpendClientResolverService;
use App\Application\Contracts\AdSpend\AdProductDailySpendRepositoryInterface;
use App\Application\Contracts\AdSpend\ProductSpendClientInterface;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\DateRange;
use Psr\Log\LoggerInterface;

/**
 * Stores the platform's product spend rows for the range unchanged, replacing what was stored for it one fetch window at a time.
 */
final readonly class SyncAdProductDailySpendUseCase
{
    // The days the product profit report groups sales by.
    private const string BUSINESS_TIMEZONE = 'Europe/London';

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
     * @throws UnexpectedApiResultException when the platform dates spend in another time zone than the profit report
     */
    public function execute(AdPlatform $platform, DateRange $range): void
    {
        $this->logger->info('Starting ad product daily spend sync', self::logContext($platform, $range));

        $client = $this->clients->clientFor($platform);
        $this->assertLondonDays($client);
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
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws UnexpectedApiResultException
     */
    private function assertLondonDays(ProductSpendClientInterface $client): void
    {
        $timeZone = $client->reportTimeZone();

        if ($timeZone === null || $timeZone === self::BUSINESS_TIMEZONE) {
            return;
        }

        $platform = $client->platform()->value;
        // Logged here because the job failure log carries only the exception's fixed message.
        $this->logger->error('Ad account time zone does not match sales dates, product spend not synced', [
            'platform' => $platform,
            'account_time_zone' => $timeZone,
            'expected_time_zone' => self::BUSINESS_TIMEZONE,
        ]);

        throw new UnexpectedApiResultException(
            $platform,
            "Ad account time zone is {$timeZone}, expected " . self::BUSINESS_TIMEZONE . ': its spend dates would not match sales dates',
        );
    }

    /**
     * @return array{platform: string, from: string, to: string}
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
