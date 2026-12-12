<?php

declare(strict_types=1);

namespace App\Application\Contracts\BingAds;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;

/**
 * Single-use OAuth `state` values: the connect callback's only CSRF guard, since the redirect carries no JWT.
 */
interface BingAdsStateStoreInterface
{
    /**
     * @throws ExternalServiceUnavailableException
     */
    public function issue(): string;

    /**
     * @throws ExternalServiceUnavailableException
     */
    public function consume(string $state): bool;
}
