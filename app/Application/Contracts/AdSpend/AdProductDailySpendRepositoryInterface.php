<?php

declare(strict_types=1);

namespace App\Application\Contracts\AdSpend;

use App\Application\AdSpend\DTOs\ProductDailySpendDTO;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\DateRange;

interface AdProductDailySpendRepositoryInterface
{
    /**
     * Replaces every stored row of the platform dated within the range with the given rows, atomically.
     *
     * @param list<ProductDailySpendDTO> $rows
     *
     * @throws DatabaseExceptionInterface
     */
    public function replaceRange(AdPlatform $platform, DateRange $range, array $rows): void;
}
