<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Data;

use Override;
use Throwable;

final class MalformedFeedDataException extends AbstractDataException
{
    public function __construct(
        public readonly string $feedName,
        public readonly string $reason,
        ?Throwable $previous = null,
    ) {
        parent::__construct('Malformed feed data', previous: $previous);
    }

    #[Override]
    public function context(): array
    {
        return ['feed_name' => $this->feedName, 'reason' => $this->reason];
    }
}
