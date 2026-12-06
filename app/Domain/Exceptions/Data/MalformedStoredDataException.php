<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Data;

use Override;
use Throwable;

final class MalformedStoredDataException extends AbstractDataException
{
    public function __construct(
        public readonly string $source,
        public readonly string $reason,
        ?Throwable $previous = null,
    ) {
        parent::__construct('Malformed stored data', previous: $previous);
    }

    #[Override]
    public function context(): array
    {
        return ['source' => $this->source, 'reason' => $this->reason];
    }
}
