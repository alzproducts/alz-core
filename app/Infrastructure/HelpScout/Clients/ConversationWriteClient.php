<?php

declare(strict_types=1);

namespace App\Infrastructure\HelpScout\Clients;

use App\Application\Contracts\HelpScout\ConversationWriteClientInterface;
use App\Application\HelpScout\Commands\CreateCustomerConversationCommand;
use App\Application\HelpScout\Requests\CreateCustomerRequestDTO;
use App\Domain\CustomerService\Enums\ConversationType;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Domain\Exceptions\Data\InsufficientDataException;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\HelpScout\HelpScoutConfig;
use App\Infrastructure\HelpScout\Mappers\CustomerMapper;
use App\Infrastructure\HelpScout\Mappers\TagMapper;
use App\Infrastructure\HelpScout\Support\SdkExceptionTranslator;
use HelpScout\Api\ApiClient;
use HelpScout\Api\Conversations\Conversation;
use HelpScout\Api\Conversations\Threads\CustomerThread;
use HelpScout\Api\Conversations\Threads\NoteThread;
use HelpScout\Api\Conversations\Threads\PhoneThread;
use HelpScout\Api\Customers\Customer;
use Illuminate\Support\Facades\Log;

final readonly class ConversationWriteClient implements ConversationWriteClientInterface
{
    private const string SERVICE_NAME = 'HelpScout';

    public function __construct(
        private ApiClient $sdkClient,
        private HelpScoutConfig $config,
        private CustomerMapper $customerMapper,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws UnexpectedApiResultException
     * @throws InsufficientDataException
     */
    public function createConversationFromCustomer(CreateCustomerConversationCommand $command): int
    {
        $customerRequest = new CreateCustomerRequestDTO(
            email: $command->email,
            name: $command->name,
            phone: $command->phone,
        );

        $customer = $this->customerMapper->toSdk($customerRequest);
        $thread = $command->type === ConversationType::Phone
            ? $this->buildPhoneThread($customer, $command->htmlBody)
            : $this->buildCustomerThread($customer, $command->htmlBody);
        $conversation = $this->buildConversation($command, $customer, $thread);

        $conversationId = SdkExceptionTranslator::execute(
            fn(): ?int => $this->sdkClient->conversations()->create($conversation),
            'conversation creation',
        );

        return self::ensureValidConversationId($conversationId);
    }

    /**
     * @throws UnexpectedApiResultException
     */
    private static function ensureValidConversationId(?int $conversationId): int
    {
        if ($conversationId === null) {
            Log::error(self::SERVICE_NAME . ' create returned null conversation ID');
            throw new UnexpectedApiResultException(self::SERVICE_NAME, 'Create returned null conversation ID');
        }

        return $conversationId;
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     */
    public function addNoteToConversation(IntId $conversationId, string $noteText, IntId $userId): void
    {
        $thread = new NoteThread();
        $thread->setText($noteText);
        $thread->setUserId($userId->value);

        SdkExceptionTranslator::execute(
            fn() => $this->sdkClient->threads()->create($conversationId->value, $thread),
            'thread creation',
            ['conversation_id' => $conversationId->value],
        );
    }

    private function buildCustomerThread(Customer $customer, string $body): CustomerThread
    {
        $thread = new CustomerThread();
        $thread->setCustomer($customer);
        $thread->setText($body);

        return $thread;
    }

    private function buildPhoneThread(Customer $customer, string $body): PhoneThread
    {
        $thread = new PhoneThread();
        $thread->setCustomer($customer);
        $thread->setText($body);

        return $thread;
    }

    private function buildConversation(
        CreateCustomerConversationCommand $command,
        Customer $customer,
        CustomerThread|PhoneThread $thread,
    ): Conversation {
        $conversation = new Conversation();
        $conversation->setMailboxId($this->config->getMailboxId($command->mailbox->value));
        $conversation->setType($command->type->value);
        $conversation->setSubject($command->subject);
        $conversation->setStatus($command->status->value);
        $conversation->setCustomer($customer);
        $conversation->addThread($thread);

        foreach (TagMapper::toSdkCollection($command->tags) as $sdkTag) {
            $conversation->addTag($sdkTag);
        }

        return $conversation;
    }
}
