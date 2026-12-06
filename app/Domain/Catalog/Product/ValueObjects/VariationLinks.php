<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

final readonly class VariationLinks
{
    public string $publicUrl;

    public function __construct(
        string $parentPublicUrl,
        public string $editWebsiteUrl,
        ?Sku $sku,
    ) {
        $this->publicUrl = $sku !== null
            ? $parentPublicUrl . '?var=' . \urlencode($sku->value)
            : $parentPublicUrl;
    }
}
