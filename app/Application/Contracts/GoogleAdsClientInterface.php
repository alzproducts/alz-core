<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Domain\AdSpend\ValueObjects\Campaign;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;

interface GoogleAdsClientInterface extends AdSpendClientInterface
{
    /**
     * @throws ExternalServiceUnavailableException
     * @throws AuthenticationExpiredException
     */
    public function verifyConnectivity(): void;

    /**
     * @return array<int, Campaign>
     *
     * @throws ExternalServiceUnavailableException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiResponseException
     */
    public function getCampaignsIncludingRemoved(): array;
}
