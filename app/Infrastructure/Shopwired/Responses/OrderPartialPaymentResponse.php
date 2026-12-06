<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Responses;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * @see https://shopwired.readme.io/reference/listorders
 */
#[MapInputName(SnakeCaseMapper::class)]
final class OrderPartialPaymentResponse extends Data
{
    public function __construct(
        public readonly ?string $type = null,
        public readonly ?float $value = null,
        public readonly ?string $data = null,
    ) {}
}
