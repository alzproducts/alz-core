<?php

declare(strict_types=1);

namespace App\Application\Contracts\Access;

use App\Domain\Access\Exceptions\InvalidAccessTokenException;
use App\Domain\Access\ValueObjects\AccessTokenClaims;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;

interface AccessTokenVerifierInterface
{
    /**
     * @throws InvalidAccessTokenException
     * @throws ExternalServiceUnavailableException
     */
    public function verify(string $token): AccessTokenClaims;
}
