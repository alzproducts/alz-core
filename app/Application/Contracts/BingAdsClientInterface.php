<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;

interface BingAdsClientInterface extends AdSpendClientInterface
{
    /**
     * @throws ExternalServiceUnavailableException
     * @throws AuthenticationExpiredException
     */
    public function verifyConnectivity(): void;
}
