<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\DTOs;

use App\Application\QuickBooks\OrderSync\Enums\OrderSyncTrigger;
use Webmozart\Assert\Assert;

final readonly class OrderChunkRunDTO
{
    public const int MAX_ATTEMPTS = 6;

    public function __construct(
        public OrderSyncChunkDTO $chunk,
        public int $attempt = 1,
    ) {
        Assert::range($attempt, 1, self::MAX_ATTEMPTS, 'A chunk is attempted a limited number of times');
    }

    public function isLastAttempt(): bool
    {
        return $this->attempt === self::MAX_ATTEMPTS;
    }

    public function claimRules(): OrderSyncClaimRulesDTO
    {
        return new OrderSyncClaimRulesDTO($this->chunk->forceRetry, $this->attempt > 1, $this->chunk->trigger === OrderSyncTrigger::Schedule);
    }

    /**
     * @param non-empty-list<int> $references
     */
    public function reattempt(array $references): self
    {
        $chunk = new OrderSyncChunkDTO(
            $this->chunk->realmId,
            $references,
            $this->chunk->forceRetry,
            $this->chunk->trigger,
            $this->chunk->runId,
        );

        return new self($chunk, $this->attempt + 1);
    }
}
