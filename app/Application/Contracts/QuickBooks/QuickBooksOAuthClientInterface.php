<?php

declare(strict_types=1);

namespace App\Application\Contracts\QuickBooks;

use App\Application\QuickBooks\Results\QuickBooksTokenGrantDTO;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use SensitiveParameter;

interface QuickBooksOAuthClientInterface
{
    public function authorizationUrl(string $state): string;

    public function expectedRealmId(): string;

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function refresh(#[SensitiveParameter] ApiKeyToken $refreshToken): QuickBooksTokenGrantDTO;

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function exchangeCode(#[SensitiveParameter] string $code): QuickBooksTokenGrantDTO;

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function revoke(#[SensitiveParameter] ApiKeyToken $refreshToken): void;
}
