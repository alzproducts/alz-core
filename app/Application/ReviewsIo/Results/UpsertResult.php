<?php

declare(strict_types=1);

namespace App\Application\ReviewsIo\Results;

final readonly class UpsertResult
{
    /**
     * @param int<0, max> $inserted
     * @param int<0, max> $updated
     */
    public function __construct(
        public int $inserted,
        public int $updated,
    ) {}

    /**
     * @return int<0, max>
     */
    public function total(): int
    {
        return $this->inserted + $this->updated;
    }

    public static function empty(): self
    {
        return new self(inserted: 0, updated: 0);
    }
}
