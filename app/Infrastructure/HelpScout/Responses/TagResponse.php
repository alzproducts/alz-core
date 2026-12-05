<?php

declare(strict_types=1);

namespace App\Infrastructure\HelpScout\Responses;

use App\Domain\CustomerService\ValueObjects\ConversationTag;
use App\Infrastructure\Contracts\DomainConvertibleInterface;
use Spatie\LaravelData\Data;

final class TagResponse extends Data implements DomainConvertibleInterface
{
    public function __construct(
        public readonly int $id,
        public readonly string $tag,
        public readonly string $color,
    ) {}

    public function toDomain(): ConversationTag
    {
        return new ConversationTag(
            id: $this->id,
            name: $this->tag,
            color: $this->color,
        );
    }
}
