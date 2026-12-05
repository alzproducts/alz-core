<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\DTOs;

final readonly class DocumentRunLabelsDTO
{
    public function __construct(
        public string $docNumberPrefix,
        public string $customerNameSuffix,
    ) {}

    public static function none(): self
    {
        return new self('', '');
    }
}
