<?php

declare(strict_types=1);

namespace App\Application\Contracts\HelpScout;

use App\Application\HelpScout\Commands\CreateCustomerConversationCommand;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Domain\Exceptions\Data\InsufficientDataException;
use App\Domain\ValueObjects\IntId;

interface ConversationWriteClientInterface
{
    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws UnexpectedApiResultException
     * @throws InsufficientDataException
     */
    public function createConversationFromCustomer(CreateCustomerConversationCommand $command): int;

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     */
    public function addNoteToConversation(IntId $conversationId, string $noteText, IntId $userId): void;
}
