<?php

declare(strict_types=1);

namespace App\Application\AdSpend\UseCases;

use App\Application\Contracts\AdSpendClientInterface;
use App\Application\Contracts\MixpanelClientInterface;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\PayloadSerializationException;
use App\Domain\ValueObjects\DateRange;
use Psr\Log\LoggerInterface;

final readonly class SyncAdSpendUseCase
{
    public function __construct(
        private AdSpendClientInterface $adClient,
        private MixpanelClientInterface $mixpanel,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ExternalServiceUnavailableException
     * @throws PayloadSerializationException
     * @throws InvalidApiResponseException
     */
    public function execute(DateRange $dateRange): void
    {
        $this->logger->info('Starting ad spend sync', [
            'from' => $dateRange->from->format('Y-m-d'),
            'to' => $dateRange->to->format('Y-m-d'),
            'source' => $this->adClient->getSource()->value,
        ]);

        $source = $this->adClient->getSource();
        $fromDate = $dateRange->from->format('Y-m-d');
        $toDate = $dateRange->to->format('Y-m-d');

        $campaigns = $this->adClient->getCampaignMetricsByDateRange($dateRange);

        if ($campaigns === []) {
            $this->logger->warning('No campaigns found for date range', [
                'from' => $fromDate,
                'to' => $toDate,
                'source' => $source->value,
            ]);

            return;
        }

        $this->mixpanel->importCampaigns($campaigns, $source);

        $this->logger->info('Ad spend sync completed', [
            'from' => $fromDate,
            'to' => $toDate,
            'source' => $source->value,
            'campaigns_synced' => \count($campaigns),
        ]);
    }
}
