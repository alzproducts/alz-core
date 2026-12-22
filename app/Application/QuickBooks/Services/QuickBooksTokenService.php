<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\Services;

use App\Application\Contracts\LockManagerInterface;
use App\Application\Contracts\QuickBooks\QuickBooksAccessTokenCacheInterface;
use App\Application\Contracts\QuickBooks\QuickBooksConnectionRepositoryInterface;
use App\Application\Contracts\QuickBooks\QuickBooksOAuthClientInterface;
use App\Application\Inventory\Enums\LockName;
use App\Application\QuickBooks\Results\QuickBooksConnectionDTO;
use App\Application\QuickBooks\Results\QuickBooksTokenGrantDTO;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\CorruptApiKeyException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\KeyEncryptionFailedException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\Infrastructure\LockAcquisitionException;
use Psr\Log\LoggerInterface;
use SensitiveParameter;

/**
 * Every refresh runs under the fail-closed token lock because Intuit rotates the refresh token on use.
 */
final readonly class QuickBooksTokenService
{
    private const string SERVICE_NAME = 'QuickBooks';

    public const int LOCK_TIMEOUT_SECONDS = 20;

    /**
     * Worst case 20 s for every holder of this lock, DisconnectQuickBooksUseCase included: one Intuit OAuth call (15 s
     * timeout, no retry) plus 5 s for the connection row and token cache reads and writes. Plus a 10 s margin.
     */
    public const int LOCK_HOLD_SECONDS = 30;

    public function __construct(
        private QuickBooksOAuthClientInterface $oauthClient,
        private QuickBooksConnectionRepositoryInterface $connections,
        private QuickBooksAccessTokenCacheInterface $accessTokens,
        private LockManagerInterface $lockManager,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws CorruptApiKeyException
     */
    public function assertConnected(): void
    {
        $this->storedConnection();
    }

    /**
     * @throws LockAcquisitionException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws CorruptApiKeyException
     * @throws KeyEncryptionFailedException
     */
    public function accessToken(): ApiKeyToken
    {
        // intentional: this read only refuses a deleted connection; a refresh re-reads it under the lock.
        $this->storedConnection();

        return $this->accessTokens->get() ?? $this->refreshUnderLock(force: false);
    }

    /**
     * @throws LockAcquisitionException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws CorruptApiKeyException
     * @throws KeyEncryptionFailedException
     */
    public function forceRefresh(): ApiKeyToken
    {
        return $this->refreshUnderLock(force: true);
    }

    /**
     * @throws LockAcquisitionException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws KeyEncryptionFailedException
     */
    public function connectWithCode(#[SensitiveParameter] string $code): void
    {
        $this->lockManager->withLock(
            LockName::QuickBooksTokenRefresh->value,
            self::LOCK_TIMEOUT_SECONDS,
            self::LOCK_HOLD_SECONDS,
            function () use ($code): void {
                $grant = $this->oauthClient->exchangeCode($code);
                $this->connections->save($grant->connection);
                $this->accessTokens->put($grant->accessToken, $grant->accessTokenExpiresAt);
            },
        );
    }

    /**
     * @throws ExternalServiceUnavailableException
     */
    public function forgetAccessToken(): void
    {
        $this->accessTokens->forget();
    }

    /**
     * @throws LockAcquisitionException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws CorruptApiKeyException
     * @throws KeyEncryptionFailedException
     */
    private function refreshUnderLock(bool $force): ApiKeyToken
    {
        return $this->lockManager->withLock(
            LockName::QuickBooksTokenRefresh->value,
            self::LOCK_TIMEOUT_SECONDS,
            self::LOCK_HOLD_SECONDS,
            function () use ($force): ApiKeyToken {
                // intentional: a contender that waited on the lock uses the token the holder just cached.
                $cached = $force ? null : $this->accessTokens->get();

                return $cached ?? $this->refreshStoredConnectionHoldingTokenLock();
            },
        );
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws CorruptApiKeyException
     * @throws KeyEncryptionFailedException
     */
    private function refreshStoredConnectionHoldingTokenLock(): ApiKeyToken
    {
        $grant = $this->oauthClient->refresh($this->storedConnection()->refreshToken);

        try {
            $this->accessTokens->put($grant->accessToken, $grant->accessTokenExpiresAt);
        } finally {
            // intentional: Intuit has already rotated the refresh token, so a cache failure must not skip the save.
            $this->saveRotated($grant);
        }

        return $grant->accessToken;
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws CorruptApiKeyException
     */
    private function storedConnection(): QuickBooksConnectionDTO
    {
        return $this->connections->find()
            ?? throw new AuthenticationExpiredException(self::SERVICE_NAME, 'No QuickBooks connection; run quickbooks:connect');
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws KeyEncryptionFailedException
     */
    private function saveRotated(QuickBooksTokenGrantDTO $grant): void
    {
        try {
            $this->connections->save($grant->connection);
        } catch (DatabaseOperationFailedException|DuplicateRecordException|ExternalServiceUnavailableException|KeyEncryptionFailedException $e) {
            // intentional: Intuit has already rotated the refresh token, so losing this write costs a reconnect.
            $this->logger->critical('QuickBooks rotated refresh token was not stored; reconnect with quickbooks:connect', [
                'exception' => $e::class,
            ]);

            throw $e;
        }
    }
}
