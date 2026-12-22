<?php

declare(strict_types=1);

namespace App\Application\Contracts\BingAds;

use App\Application\BingAds\Results\BingAdsConnectionDTO;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use SensitiveParameter;

interface BingAdsOAuthClientInterface
{
    public function authorizationUrl(string $state): string;

    public function redirectUri(): string;

    /**
     * The connection to store: the consented refresh token, keyed to the configured refresh token
     * so a stale configured value never overrides the consent, while a newly configured one still does.
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function exchangeCode(#[SensitiveParameter] string $code): BingAdsConnectionDTO;
}
