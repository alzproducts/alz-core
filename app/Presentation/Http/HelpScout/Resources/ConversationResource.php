<?php

declare(strict_types=1);

namespace App\Presentation\Http\HelpScout\Resources;

use App\Domain\CustomerService\ValueObjects\Conversation;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @mixin Conversation
 */
final class ConversationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return \array_filter([
            'id' => $this->id,
            'number' => $this->number,
            'subject' => $this->subject,
            'status' => $this->status,
            'createdAt' => $this->createdAt->format(DateTimeInterface::ATOM),
            'updatedAt' => $this->updatedAt?->format(DateTimeInterface::ATOM),
            'userUpdatedAt' => $this->userUpdatedAt?->format(DateTimeInterface::ATOM),
            'mailboxName' => $this->mailboxName,
            'primaryCustomer' => $this->customer !== null ? new CustomerResource($this->customer) : null,
            'assignee' => $this->assignee !== null ? new AssigneeResource($this->assignee) : null,
            'tags' => TagResource::collection($this->tags),
            'customerWaitingSince' => $this->buildCustomerWaitingSince(),
            'snooze' => $this->snooze !== null ? new SnoozeResource($this->snooze) : null,
        ], static fn(mixed $value): bool => $value !== null);
    }

    /**
     * @return array{time: string, friendly?: string}|null
     */
    private function buildCustomerWaitingSince(): ?array
    {
        if ($this->customerWaitingSince === null) {
            return null;
        }

        return \array_filter([
            'time' => $this->customerWaitingSince->format(DateTimeInterface::ATOM),
            'friendly' => $this->customerWaitingFriendly,
        ], static fn(mixed $value): bool => $value !== null);
    }
}
