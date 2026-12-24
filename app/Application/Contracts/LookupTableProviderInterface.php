<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\MalformedStoredDataException;

interface LookupTableProviderInterface
{
    public function getTableKey(): string;

    public function getSourceName(): string;

    /**
     * @return list<string>
     */
    public function getHeaders(): array;

    /**
     * @return array<int, array<int, string>>
     *
     * @throws AuthenticationExpiredException
     * @throws DatabaseExceptionInterface
     * @throws ExternalServiceUnavailableException
     * @throws MalformedStoredDataException
     * @throws InvalidApiResponseException
     */
    public function fetchRows(): array;
}
