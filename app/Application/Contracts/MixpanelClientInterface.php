<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Domain\AdSpend\Enums\AdSource;
use App\Domain\AdSpend\ValueObjects\CampaignMetrics;
use App\Domain\Catalog\Order\ValueObjects\Order;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\PayloadSerializationException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Domain\Exceptions\InvalidConfigurationException;
use DateTimeImmutable;

interface MixpanelClientInterface
{
    /**
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ExternalServiceUnavailableException
     */
    public function verifyConnectivity(): void;

    /**
     * @param array<int, CampaignMetrics> $campaigns
     *
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ExternalServiceUnavailableException
     * @throws PayloadSerializationException
     */
    public function importCampaigns(array $campaigns, AdSource $source): void;

    /**
     * @param array<int, string> $headers
     * @param array<int, array<int, string>> $rows
     *
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws InvalidConfigurationException
     * @throws ExternalServiceUnavailableException
     */
    public function replaceLookupTable(string $tableKey, array $headers, array $rows): void;

    /**
     * @return array<string>
     *
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ExternalServiceUnavailableException
     * @throws UnexpectedApiResultException
     */
    public function getExistingOrderHashes(DateTimeImmutable $from, DateTimeImmutable $to): array;

    /**
     * @param array<int, Order> $orders
     * @param array<int, bool> $customerTradeMap
     *
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ExternalServiceUnavailableException
     * @throws PayloadSerializationException
     */
    public function importOrders(array $orders, array $customerTradeMap): void;
}
