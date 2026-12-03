<?php

declare(strict_types=1);

namespace App\Infrastructure\HelpScout\Responses;

use App\Domain\CustomerService\ValueObjects\Conversation as DomainConversation;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\Contracts\DomainConvertibleInterface;
use DateMalformedStringException;
use DateTimeImmutable;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * HelpScout conversation from API response.
 *
 * Parsed from HelpScout API JSON. Uses camelCase property names
 * to match the API response directly.
 */
final class ConversationResponse extends Data implements DomainConvertibleInterface
{
    /**
     * @param array<TagResponse>|null $tags
     */
    public function __construct(
        public readonly int $id,
        public readonly int $number,
        public readonly string $status,
        public readonly string $type,
        public readonly ?int $mailboxId,
        public readonly ?int $folderId,
        public readonly string $createdAt,
        public readonly ?string $updatedAt,
        public readonly ?string $userUpdatedAt,
        public readonly ?string $closedAt,
        public readonly ?CustomerResponse $primaryCustomer,
        public readonly ?AssigneeResponse $assignee,
        public readonly ?CustomerWaitingSinceResponse $customerWaitingSince,
        public readonly ?SnoozeResponse $snooze,
        #[DataCollectionOf(TagResponse::class)]
        public readonly ?array $tags,
        public readonly ?string $preview,
        public readonly ?int $threads,
        // intentional: HelpScout omits the key for subject-less conversations; Spatie needs a default to accept a missing key, which must sit last.
        public readonly ?string $subject = null,
    ) {}

    /**
     * Transform to Domain value object.
     *
     * @throws InvalidApiResponseException When date format is invalid
     */
    public function toDomain(): DomainConversation
    {
        [$createdAt, $updatedAt, $userUpdatedAt, $customerWaitingSince] = $this->parseDates();

        return new DomainConversation(
            id: $this->id,
            number: $this->number,
            subject: $this->subject,
            status: $this->status,
            mailboxId: $this->mailboxId ?? 0,
            createdAt: $createdAt,
            updatedAt: $updatedAt,
            userUpdatedAt: $userUpdatedAt,
            customerWaitingSince: $customerWaitingSince,
            snooze: $this->snooze?->toDomain(),
            tags: \array_values(\array_map(static fn(TagResponse $t) => $t->toDomain(), $this->tags ?? [])),
            customer: $this->primaryCustomer?->toDomain(),
            assignee: $this->assignee?->toDomain(),
            customerWaitingFriendly: $this->customerWaitingSince?->friendly,
        );
    }

    /**
     * Parse all date strings into DateTimeImmutable objects.
     *
     * @return array{DateTimeImmutable, DateTimeImmutable|null, DateTimeImmutable|null, DateTimeImmutable|null}
     *
     * @throws InvalidApiResponseException When date format is invalid
     */
    private function parseDates(): array
    {
        try {
            return [
                new DateTimeImmutable($this->createdAt),
                $this->updatedAt !== null ? new DateTimeImmutable($this->updatedAt) : null,
                $this->userUpdatedAt !== null ? new DateTimeImmutable($this->userUpdatedAt) : null,
                $this->customerWaitingSince !== null ? new DateTimeImmutable($this->customerWaitingSince->time) : null,
            ];
        } catch (DateMalformedStringException $e) {
            throw new InvalidApiResponseException(
                serviceName: 'HelpScout',
                message: "Invalid date format in conversation {$this->id}",
                previous: $e,
            );
        }
    }
}
