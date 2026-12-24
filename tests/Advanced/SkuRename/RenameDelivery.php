<?php

declare(strict_types=1);

namespace Tests\Advanced\SkuRename;

/**
 * What one delivery of the rename job did.
 */
final readonly class RenameDelivery
{
    /**
     * @param ?string $changeId the change it stored, if it got that far
     * @param bool $isRetried whether the job asked for another attempt; a dead worker cannot
     */
    public function __construct(
        public ?string $changeId,
        public SkuPair $before,
        public SkuPair $after,
        public bool $calledShopwired,
        public bool $isRetried,
    ) {}

    public function leftSystemsOnDifferentSkus(): bool
    {
        return ! $this->after->isInStep() && ! $this->after->equals($this->before);
    }
}
