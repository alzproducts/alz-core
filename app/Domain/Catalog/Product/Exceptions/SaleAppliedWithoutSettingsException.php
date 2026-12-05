<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Exceptions;

use App\Domain\Exceptions\Api\PermanentApiFailure;
use Override;

final class SaleAppliedWithoutSettingsException extends PermanentApiFailure
{
    public function __construct(
        public readonly int $productId,
    ) {
        parent::__construct('shopwired', 'Product added to the sale category with default sale fields: its sale settings are missing');
    }

    #[Override]
    public function context(): array
    {
        return [
            ...parent::context(),
            'product_id' => $this->productId,
        ];
    }
}
