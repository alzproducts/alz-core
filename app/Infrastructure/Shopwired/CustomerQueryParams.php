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
        public ?CustomerSort $sort = null,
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

    public function withTrade(?bool $trade): self
    {
        return new self($this->baseParams, $trade, $this->email, $this->sort);
    }

    public function withEmail(?string $email): self
    {
        return new self($this->baseParams, $this->trade, $email, $this->sort);
    }

    public function withSort(?CustomerSort $sort): self
    {
        return new self($this->baseParams, $this->trade, $this->email, $sort);
    }

    public function withBaseParams(ShopwiredQueryParams $baseParams): self
    {
        return new self($baseParams, $this->trade, $this->email, $this->sort);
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
