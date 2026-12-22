<?php

declare(strict_types=1);

namespace App\Application\Conversion\CallTracking\UseCases;

use App\Application\Contracts\Conversion\CallTracking\CallTrackingCallRepositoryInterface;
use App\Application\Contracts\HelpScout\ConversationWriteClientInterface;
use App\Application\Conversion\CallTracking\Resolvers\ExistingCallConversationResolver;
use App\Application\HelpScout\Commands\CreateCustomerConversationCommand;
use App\Domain\Conversion\CallTracking\Enums\CallStatus;
use App\Domain\Conversion\CallTracking\ValueObjects\CallTrackingCall;
use App\Domain\CustomerService\Enums\ConversationStatus;
use App\Domain\CustomerService\Enums\ConversationType;
use App\Domain\CustomerService\Enums\Mailbox;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Domain\Exceptions\Data\InsufficientDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

final readonly class ProcessInboundCallUseCase
{
    public function __construct(
        private CallTrackingCallRepositoryInterface $repository,
        private ConversationWriteClientInterface $conversationClient,
        private ExistingCallConversationResolver $existingConversation,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InsufficientDataException
     * @throws InvalidApiRequestException
     * @throws UnexpectedApiResultException
     */
    public function execute(
        string $callSid,
        string $callerPhoneNumber,
        string $trackingNumberDialled,
    ): void {
        $this->logger->info('Processing inbound call', [
            'call_sid' => $callSid,
            'tracking_number' => $trackingNumberDialled,
        ]);

        $isFirstAttempt = $this->repository->saveOrIgnore(
            self::buildCall($callSid, $callerPhoneNumber, $trackingNumberDialled),
        );
        $command = self::buildPhoneConversationCommand($callSid, $callerPhoneNumber);

        $this->linkConversation($callSid, $isFirstAttempt
            ? $this->openConversation($command)
            : $this->findOrOpenConversation($callSid, $command));
    }

    /**
     * An earlier attempt may have opened the conversation without storing its ID.
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InsufficientDataException
     * @throws InvalidApiRequestException
     * @throws UnexpectedApiResultException
     */
    private function findOrOpenConversation(string $callSid, CreateCustomerConversationCommand $command): IntId
    {
        return $this->existingConversation->resolve($callSid, $command->subject) ?? $this->openConversation($command);
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InsufficientDataException
     * @throws InvalidApiRequestException
     * @throws UnexpectedApiResultException
     */
    private function openConversation(CreateCustomerConversationCommand $command): IntId
    {
        return IntId::from($this->conversationClient->createConversationFromCustomer($command));
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function linkConversation(string $callSid, IntId $conversationId): void
    {
        $this->repository->setHelpScoutConversationIdByCallSid($callSid, $conversationId);

        $this->logger->info('Inbound call processed', [
            'call_sid' => $callSid,
            'helpscout_conversation_id' => $conversationId->value,
        ]);
    }

    private static function buildCall(string $callSid, string $callerPhone, string $trackingNumberDialled): CallTrackingCall
    {
        return new CallTrackingCall(
            callSid: $callSid,
            trackingNumberDialled: $trackingNumberDialled,
            callerPhoneNumber: $callerPhone,
            callStatus: CallStatus::Initiated,
        );
    }

    private static function buildPhoneConversationCommand(string $callSid, string $callerPhone): CreateCustomerConversationCommand
    {
        return new CreateCustomerConversationCommand(
            email: null,
            name: $callerPhone,
            subject: 'Inbound call from ' . $callerPhone,
            // intentional: a retry finds this conversation by searching for the call SID in its body
            htmlBody: 'This is a Tracked Conversion Call<br>Call reference: ' . $callSid,
            mailbox: Mailbox::Support,
            type: ConversationType::Phone,
            status: ConversationStatus::Active,
            phone: $callerPhone,
        );
    }
}
