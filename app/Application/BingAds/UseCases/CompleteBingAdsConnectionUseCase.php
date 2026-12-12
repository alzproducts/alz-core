<?php

declare(strict_types=1);

namespace App\Application\BingAds\UseCases;

use App\Application\BingAds\Results\BingAdsCallbackResult;
use App\Application\Contracts\BingAds\BingAdsConnectionRepositoryInterface;
use App\Application\Contracts\BingAds\BingAdsOAuthClientInterface;
use App\Application\Contracts\BingAds\BingAdsStateStoreInterface;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\KeyEncryptionFailedException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Psr\Log\LoggerInterface;
use SensitiveParameter;

final readonly class CompleteBingAdsConnectionUseCase
{
    private const string STATE_PATTERN = '/^[a-f0-9]{64}$/D';

    public function __construct(
        private BingAdsStateStoreInterface $states,
        private BingAdsOAuthClientInterface $oauthClient,
        private BingAdsConnectionRepositoryInterface $connections,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws KeyEncryptionFailedException
     */
    public function execute(?string $state, #[SensitiveParameter] ?string $code): BingAdsCallbackResult
    {
        $this->logger->info('Bing Ads connection callback received');

        $rejection = $this->rejection($state, $code);
        if ($rejection !== null || $code === null) {
            $rejection ??= BingAdsCallbackResult::MissingCode;
            $this->logger->warning('Bing Ads connection callback rejected', ['outcome' => $rejection->value]);

            return $rejection;
        }

        $this->connections->save($this->oauthClient->exchangeCode($code));

        $this->logger->info('Bing Ads connection stored');

        return BingAdsCallbackResult::Connected;
    }

    /**
     * @throws ExternalServiceUnavailableException
     */
    private function rejection(?string $state, #[SensitiveParameter] ?string $code): ?BingAdsCallbackResult
    {
        // intentional: the pattern check runs before the store sees attacker-controlled input.
        if ($state === null || \preg_match(self::STATE_PATTERN, $state) !== 1 || !$this->states->consume($state)) {
            return BingAdsCallbackResult::InvalidState;
        }

        return ($code === null || $code === '') ? BingAdsCallbackResult::MissingCode : null;
    }
}
