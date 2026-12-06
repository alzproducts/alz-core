<?php

declare(strict_types=1);

namespace App\Infrastructure\HelpScout\Responses;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

final class ConversationsResponse extends Data
{
    /**
     * @param array<ConversationResponse> $conversations
     */
    public function __construct(
        #[DataCollectionOf(ConversationResponse::class)]
        public readonly array $conversations,
        public readonly PageResponse $page,
    ) {}

}
