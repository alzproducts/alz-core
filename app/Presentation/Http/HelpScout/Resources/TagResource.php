<?php

declare(strict_types=1);

namespace App\Presentation\Http\HelpScout\Resources;

use App\Domain\CustomerService\ValueObjects\ConversationTag;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @mixin ConversationTag
 */
final class TagResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return \array_filter([
            'id' => $this->id,
            'tag' => $this->name,
            'color' => $this->color,
        ], static fn(mixed $value): bool => $value !== null);
    }
}
