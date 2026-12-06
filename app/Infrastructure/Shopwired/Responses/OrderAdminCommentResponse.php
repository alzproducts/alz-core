<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Responses;

use App\Domain\Catalog\Order\ValueObjects\OrderAdminComment;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * @see https://shopwired.readme.io/reference/listorders
 */
#[MapInputName(SnakeCaseMapper::class)]
final class OrderAdminCommentResponse extends Data
{
    public function __construct(
        public readonly int $id,
        public readonly ?string $created = null,
        public readonly ?string $content = null,
        #[MapInputName('status_id')]
        public readonly ?int $statusId = null,
    ) {}

    public function toDomain(): OrderAdminComment
    {
        return new OrderAdminComment(
            externalId: $this->id,
            content: $this->content ?? '',
            createdAt: $this->parseCreatedAt() ?? new DateTimeImmutable(),
            statusId: $this->statusId,
        );
    }

    private function parseCreatedAt(): ?CarbonImmutable
    {
        if ($this->created === null || $this->created === '') {
            return null;
        }

        return CarbonImmutable::parse($this->created);
    }
}
