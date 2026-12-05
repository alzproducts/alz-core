<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications\Listeners;

use App\Domain\Catalog\Product\ValueObjects\ProductView;

final readonly class PricingAlertProductContext
{
    private function __construct(
        public ?string $title,
        public ?string $publicUrl,
    ) {}

    public static function fromView(ProductView $view): self
    {
        return new self($view->title, $view->links->publicUrl);
    }

    public static function unavailable(): self
    {
        return new self(null, null);
    }
}
