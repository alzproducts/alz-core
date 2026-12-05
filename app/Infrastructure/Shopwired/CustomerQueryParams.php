<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired;

use App\Infrastructure\Shopwired\Contracts\PaginatableQueryParamsInterface;
use App\Infrastructure\Shopwired\Enums\CustomerSort;

/**
 * @internal
 */
final readonly class CustomerQueryParams implements PaginatableQueryParamsInterface
{
    public function __construct(
        private ShopwiredQueryParams $baseParams = new ShopwiredQueryParams(),
        public ?bool $trade = null,
        public ?string $email = null,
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
     * @noinspection PhpUnnecessaryStaticReferenceInspection*/
    public function nextPage(): static
    {
        return new self(
            baseParams: $this->baseParams->nextPage(),
            trade: $this->trade,
            email: $this->email,
        );
    }

    public function withCount(int $count): self
    {
        return new self(
            baseParams: $this->baseParams->withCount($count),
            trade: $this->trade,
            email: $this->email,
        );
    }

    public function withOffset(int $offset): self
    {
        return new self(
            baseParams: $this->baseParams->withOffset($offset),
            trade: $this->trade,
            email: $this->email,
        );
    }

    public function withTrade(?bool $trade): self
    {
        return new self(
            baseParams: $this->baseParams,
            trade: $trade,
            email: $this->email,
        );
    }

    public function withEmail(?string $email): self
    {
        return new self(
            baseParams: $this->baseParams,
            trade: $this->trade,
            email: $email,
        );
    }

    public function withSort(?CustomerSort $sort): self
    {
        return new self(
            baseParams: $this->baseParams->withSort($sort?->value),
            trade: $this->trade,
            email: $this->email,
        );
    }

    public function withBaseParams(ShopwiredQueryParams $baseParams): self
    {
        return new self(
            baseParams: $baseParams,
            trade: $this->trade,
            email: $this->email,
        );
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        $query = $this->baseParams->toArray();

        if ($this->trade !== null) {
            $query['trade'] = $this->trade ? '1' : '0';
        }

        if ($this->email !== null) {
            $query['email'] = $this->email;
        }

        return $query;
    }

    public function isFirstPage(): bool
    {
        return $this->baseParams->isFirstPage();
    }
}
