<?php

declare(strict_types=1);

namespace App\Domain\ContactSubmission\ValueObjects;

use App\Domain\ContactSubmission\Enums\ProductSource;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\IntId;
use Webmozart\Assert\Assert;

final readonly class SelectedProduct
{
    public function __construct(
        public IntId $productId,
        public ?string $sku = null,
        public ?string $title = null,
        public ?Money $price = null,
        public ?string $url = null,
        public ?ProductSource $source = null,
        public ?string $manualUrl = null,
        public ?int $quantity = null,
    ) {
        if ($quantity !== null) {
            Assert::range($quantity, 1, 999, 'Quantity must be between 1 and 999');
        }
    }
}
