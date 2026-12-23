<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;

interface SaleSettingsRepositoryInterface
{
    /**
     * @throws DatabaseExceptionInterface
     */
    public function save(IntId $productId, SaleSettings $settings): void;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function findByProduct(IntId $productId): ?SaleSettings;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function deleteUnlessSavedAfter(IntId $productId, DateTimeImmutable $time): void;

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function deleteUnlessSaleStarting(IntId $productId): void;
}
