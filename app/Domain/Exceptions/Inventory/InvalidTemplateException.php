<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Inventory;

use App\Domain\Exceptions\AbstractDomainException;
use Override;

final class InvalidTemplateException extends AbstractDomainException
{
    public function __construct(
        public readonly string $templateSku,
        public readonly string $reason,
    ) {
        parent::__construct('Invalid template stock item');
    }

    public static function noDefaultSupplier(string $templateSku): self
    {
        return new self($templateSku, 'no default supplier configured');
    }

    #[Override]
    public function context(): array
    {
        return [
            'template_sku' => $this->templateSku,
            'reason' => $this->reason,
        ];
    }
}
