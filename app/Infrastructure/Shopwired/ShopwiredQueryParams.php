<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired;

use App\Infrastructure\Shopwired\Contracts\PaginatableQueryParamsInterface;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * @internal
 */
final readonly class ShopwiredQueryParams implements PaginatableQueryParamsInterface
{
    public const int MAX_COUNT = 100;

    public const int DEFAULT_COUNT = 50;

    /**
     * @param list<string> $embeds
     * @param list<string> $fields
     */
    public function __construct(
        public int $count = self::DEFAULT_COUNT,
        public int $offset = 0,
        public array $embeds = [],
        public ?string $sort = null,
        public array $fields = [],
    ) {
        if (($count < 1) || ($count > self::MAX_COUNT)) {
            throw new InvalidArgumentException(
                \sprintf('Count must be between 1 and %d, got %d', self::MAX_COUNT, $count),
            );
        }

        if ($offset < 0) {
            throw new InvalidArgumentException(
                \sprintf('Offset must be non-negative, got %d', $offset),
            );
        }
    }

    public function getCount(): int
    {
        return $this->count;
    }

    public static function forBulkFetch(): self
    {
        return new self(count: self::MAX_COUNT);
    }

    public function withCount(int $count): self
    {
        return new self($count, $this->offset, $this->embeds, $this->sort, $this->fields);
    }

    public function withOffset(int $offset): self
    {
        return new self($this->count, $offset, $this->embeds, $this->sort, $this->fields);
    }

    /**
     * @param list<string> $embeds
     */
    public function withEmbeds(array $embeds): self
    {
        /** @var list<string> $embeds */
        return new self($this->count, $this->offset, $embeds, $this->sort, $this->fields);
    }

    public function withSort(?string $sort): self
    {
        return new self($this->count, $this->offset, $this->embeds, $sort, $this->fields);
    }

    /**
     * @param list<string> $fields
     */
    public function withFields(array $fields): self
    {
        /** @var list<string> $fields */
        return new self($this->count, $this->offset, $this->embeds, $this->sort, $fields);
    }

    /** @noinspection PhpUnnecessaryStaticReferenceInspection */
    public function nextPage(): static
    {
        return new self($this->count, $this->offset + $this->count, $this->embeds, $this->sort, $this->fields);
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        $query = [
            'count' => $this->count,
            'offset' => $this->offset,
        ];

        if ($this->sort !== null) {
            $query['sort'] = $this->sort;
        }

        if ($this->embeds !== []) {
            $query['embed'] = \implode(',', $this->embeds);
        }

        if ($this->fields !== []) {
            $query['fields'] = \implode(',', $this->fieldsWithEmbeds());
        }

        return $query;
    }

    /**
     * @return list<string>
     */
    private function fieldsWithEmbeds(): array
    {
        $embeddedFields = \array_map(Str::camel(...), $this->embeds);

        return \array_values(\array_unique([...$this->fields, ...$embeddedFields]));
    }

    public function isFirstPage(): bool
    {
        return $this->offset === 0;
    }
}
