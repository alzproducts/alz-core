<?php

declare(strict_types=1);

namespace App\Application\Contracts\HelpScout;

use App\Domain\CustomerService\ValueObjects\Mailbox;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;

interface MailboxesClientInterface
{
    /**
     * @return list<Mailbox>
     *
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function list(): array;
}
