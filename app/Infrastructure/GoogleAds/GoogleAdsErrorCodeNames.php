<?php

declare(strict_types=1);

namespace App\Infrastructure\GoogleAds;

final readonly class GoogleAdsErrorCodeNames
{
    /**
     * @param list<string> $decoded
     */
    public function __construct(
        public array $decoded,
        public int $undecodableCount,
    ) {}

    public function consistsOnlyOf(string $codeName): bool
    {
        return $this->undecodableCount === 0
            && $this->decoded !== []
            && \array_all($this->decoded, static fn(string $decodedName): bool => $decodedName === $codeName);
    }

    public function appendTo(string $message): string
    {
        if ($this->decoded === []) {
            return $message;
        }

        return $message . ' [' . \implode(', ', $this->decoded) . ']';
    }
}
