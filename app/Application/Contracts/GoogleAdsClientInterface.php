<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Domain\AdSpend\ValueObjects\Campaign;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;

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
     */
    public function getCampaignsIncludingRemoved(): array;
}
