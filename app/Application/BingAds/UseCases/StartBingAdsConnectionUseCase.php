<?php

declare(strict_types=1);

namespace App\Application\BingAds\UseCases;

use App\Application\BingAds\Results\BingAdsConsentResult;
use App\Application\Contracts\BingAds\BingAdsOAuthClientInterface;
use App\Application\Contracts\BingAds\BingAdsStateStoreInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use Psr\Log\LoggerInterface;

final readonly class StartBingAdsConnectionUseCase
{
    public function __construct(
        private BingAdsStateStoreInterface $states,
        private BingAdsOAuthClientInterface $oauthClient,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws ExternalServiceUnavailableException
     */
    public function execute(): BingAdsConsentResult
    {
        $this->logger->info('Bing Ads connection started');

        $consent = new BingAdsConsentResult(
            url: $this->oauthClient->authorizationUrl($this->states->issue()),
            redirectUri: $this->oauthClient->redirectUri(),
        );

        $this->logger->info('Bing Ads consent URL issued');

        return $consent;
    }
}
