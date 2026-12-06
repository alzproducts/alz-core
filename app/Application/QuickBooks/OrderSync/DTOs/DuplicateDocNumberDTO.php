<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\DTOs;

final readonly class DuplicateDocNumberDTO
{
    /**
     * @param string                    $docNumber
     * @param list<ExistingDocumentDTO> $documents
     */
    public function __construct(
        public string $docNumber,
        public array $documents,
    ) {}
}
