<?php

declare(strict_types=1);

namespace App\Application\Contracts\QuickBooks;

use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use DateTimeImmutable;
use SensitiveParameter;

interface QuickBooksAccessTokenCacheInterface
{
    /**
     * @throws ExternalServiceUnavailableException
     */
    public function get(): ?ApiKeyToken;

    /**
     * @throws ExternalServiceUnavailableException
     */
    public function put(#[SensitiveParameter] ApiKeyToken $accessToken, DateTimeImmutable $expiresAt): void;

    /**
     * @throws ExternalServiceUnavailableException
     */
    public function forget(): void;
}
