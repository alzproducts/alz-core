<?php

declare(strict_types=1);

namespace App\Application\Contracts\HelpScout;

use App\Domain\CustomerService\ValueObjects\SupportAgent;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;

interface AgentsClientInterface
{
    /**
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function findByEmail(string $email): ?SupportAgent;

    /**
     * @return list<SupportAgent>
     *
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function list(): array;
}
