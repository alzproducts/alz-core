<?php

declare(strict_types=1);

namespace App\Presentation\Http\HelpScout\Resources;

use App\Domain\CustomerService\ValueObjects\ConversationSnooze;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @mixin ConversationSnooze
 */
final class SnoozeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return \array_filter([
            'snoozedBy' => $this->snoozedByUserId,
            'snoozedUntil' => $this->snoozedUntil->format(DateTimeInterface::ATOM),
            'unsnoozeOnCustomerReply' => $this->unsnoozeOnCustomerReply,
        ], static fn(mixed $value): bool => $value !== null);
    }
}
