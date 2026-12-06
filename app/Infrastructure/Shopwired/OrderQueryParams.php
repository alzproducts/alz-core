<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired;

use App\Infrastructure\Shopwired\Contracts\PaginatableQueryParamsInterface;
use App\Infrastructure\Shopwired\Enums\OrderSort;

/**
 * @internal
 */
final readonly class OrderQueryParams implements PaginatableQueryParamsInterface
{
    public function __construct(
        private ShopwiredQueryParams $baseParams = new ShopwiredQueryParams(),
        public ?int $from = null,
        public ?int $to = null,
        public ?int $status = null,
        public ?bool $archived = null,
    ) {}

    public static function forBulkFetch(): self
    {
        return new self(baseParams: ShopwiredQueryParams::forBulkFetch());
    }

    public function getCount(): int
    {
        return $this->baseParams->getCount();
    }

    /**
     * @noinspection PhpUnnecessaryStaticReferenceInspection
     */
    public function nextPage(): static
    {
        return new self(
            baseParams: $this->baseParams->nextPage(),
            from: $this->from,
            to: $this->to,
            status: $this->status,
            archived: $this->archived,
        );
    }

    public function withCount(int $count): self
    {
        return new self(
            baseParams: $this->baseParams->withCount($count),
            from: $this->from,
            to: $this->to,
            status: $this->status,
            archived: $this->archived,
        );
    }

    public function withOffset(int $offset): self
    {
        return new self(
            baseParams: $this->baseParams->withOffset($offset),
            from: $this->from,
            to: $this->to,
            status: $this->status,
            archived: $this->archived,
        );
    }

    public function withFrom(?int $from): self
    {
        return new self(
            baseParams: $this->baseParams,
            from: $from,
            to: $this->to,
            status: $this->status,
            archived: $this->archived,
        );
    }

    public function withTo(?int $to): self
    {
        return new self(
            baseParams: $this->baseParams,
            from: $this->from,
            to: $to,
            status: $this->status,
            archived: $this->archived,
        );
    }

    public function withStatus(?int $status): self
    {
        return new self(
            baseParams: $this->baseParams,
            from: $this->from,
            to: $this->to,
            status: $status,
            archived: $this->archived,
        );
    }

    public function withArchived(?bool $archived): self
    {
        return new self(
            baseParams: $this->baseParams,
            from: $this->from,
            to: $this->to,
            status: $this->status,
            archived: $archived,
        );
    }

    public function withBaseParams(ShopwiredQueryParams $baseParams): self
    {
        return new self(
            baseParams: $baseParams,
            from: $this->from,
            to: $this->to,
            status: $this->status,
            archived: $this->archived,
        );
    }

    public function withSort(OrderSort $sort): self
    {
        return new self(
            baseParams: $this->baseParams->withSort($sort->value),
            from: $this->from,
            to: $this->to,
            status: $this->status,
            archived: $this->archived,
        );
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        $query = $this->baseParams->toArray();

        if ($this->from !== null) {
            $query['from'] = $this->from;
        }

        if ($this->to !== null) {
            $query['to'] = $this->to;
        }

        if ($this->status !== null) {
            $query['status'] = $this->status;
        }

        if ($this->archived !== null) {
            $query['archived'] = $this->archived ? '1' : '0';
        }

        return $query;
    }

    public function isFirstPage(): bool
    {
        return $this->baseParams->isFirstPage();
    }
}
