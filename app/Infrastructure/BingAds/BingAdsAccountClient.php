<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use GuzzleHttp\ClientInterface;
use Microsoft\MsAds\Rest\Api\CustomerManagementServiceApi;
use Microsoft\MsAds\Rest\Configuration;
use Microsoft\MsAds\Rest\Model\CustomerManagementService\CurrencyCode;
use Microsoft\MsAds\Rest\Model\CustomerManagementService\GetAccountRequest;
use Microsoft\MsAds\Rest\Model\CustomerManagementService\GetAccountResponse;

final readonly class BingAdsAccountClient
{
    public function __construct(
        private BingAdsRestTransport $rest,
        private string $accountId,
        private ?ClientInterface $http = null,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws UnexpectedApiResultException when the account is not in pounds
     */
    public function requirePounds(): void
    {
        $response = $this->rest->call(
            fn(Configuration $configuration, string $environment): array => new CustomerManagementServiceApi($this->http, $configuration, null, $environment)
                ->getAccountWithHttpInfo(new GetAccountRequest(['AccountId' => $this->accountId])),
            GetAccountResponse::class,
        );

        $currency = BingAdsRestTransport::stringOrNull($response->getAccount()?->getCurrencyCode());

        if ($currency !== CurrencyCode::GBP) {
            throw new UnexpectedApiResultException(
                'Bing Ads',
                \sprintf('Account currency must be GBP, got %s. Our domain model assumes costs are in British pounds.', $currency ?? 'none'),
            );
        }
    }
}
