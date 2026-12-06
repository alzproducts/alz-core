<?php

declare(strict_types=1);

namespace App\Application\Contracts\ClickUp;

use App\Application\ClickUp\DTOs\ClickUpUserDataDTO;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;

interface UsersClientInterface
{
    /**
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getUser(ApiKeyToken $token): ClickUpUserDataDTO;
}
