<?php

declare(strict_types=1);

namespace App\Domain\ContactSubmission\Exceptions;

use App\Domain\ContactSubmission\Enums\PotentialConversionSource;
use App\Domain\Exceptions\AbstractDomainException;

final class OperationNotSupportedForSourceException extends AbstractDomainException
{
    public function __construct(
        public readonly string $sourceId,
        public readonly PotentialConversionSource $source,
        public readonly string $operation,
    ) {
        parent::__construct('This operation is not supported for the conversion row source.');
    }

    /**
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return [
            'source_id' => $this->sourceId,
            'source' => $this->source->value,
            'operation' => $this->operation,
        ];
    }
}
