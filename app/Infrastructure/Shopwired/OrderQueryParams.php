<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired;

use App\Infrastructure\Shopwired\Contracts\PaginatableQueryParamsInterface;
use App\Infrastructure\Shopwired\Enums\OrderSort;
use DateTimeImmutable;

/**
 * @internal
 */
final readonly class OrderQueryParams implements PaginatableQueryParamsInterface
{
    public function __construct(
        private ShopwiredQueryParams $baseParams = new ShopwiredQueryParams(),
        public ?DateTimeImmutable $from = null,
        public ?DateTimeImmutable $to = null,
        public ?int $status = null,
        public ?bool $archived = null,
        public ?OrderSort $sort = null,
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
        return $this->withBaseParams($this->baseParams->nextPage());
    }

    public function withCount(int $count): self
    {
        return $this->withBaseParams($this->baseParams->withCount($count));
    }

    public function withOffset(int $offset): self
    {
        return $this->withBaseParams($this->baseParams->withOffset($offset));
    }

    public function withFrom(?DateTimeImmutable $from): self
    {
        return new self($this->baseParams, $from, $this->to, $this->status, $this->archived, $this->sort);
    }

    public function withTo(?DateTimeImmutable $to): self
    {
        return new self($this->baseParams, $this->from, $to, $this->status, $this->archived, $this->sort);
    }

    public function withStatus(?int $status): self
    {
        return new self($this->baseParams, $this->from, $this->to, $status, $this->archived, $this->sort);
    }

    public function withArchived(?bool $archived): self
    {
        return new self($this->baseParams, $this->from, $this->to, $this->status, $archived, $this->sort);
    }

    public function withBaseParams(ShopwiredQueryParams $baseParams): self
    {
        return new self($baseParams, $this->from, $this->to, $this->status, $this->archived, $this->sort);
    }

    public function withSort(?OrderSort $sort): self
    {
        return new self($this->baseParams, $this->from, $this->to, $this->status, $this->archived, $sort);
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        $query = $this->baseParams->toArray();

        if ($this->sort !== null) {
            $query['sort'] = $this->sort->value;
        }

        if ($this->from !== null) {
            $query['from'] = $this->from->getTimestamp();
        }

        if ($this->to !== null) {
            $query['to'] = $this->to->getTimestamp();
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
