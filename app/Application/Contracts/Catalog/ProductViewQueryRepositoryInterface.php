<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\BestSellerLabels\BestSellerLabelChangesResult;
use App\Application\Catalog\DTOs\CreditTierLabelChangeDTO;
use App\Application\Catalog\DTOs\MarginTierAssignmentDTO;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\IntId;

interface ProductViewQueryRepositoryInterface
{
    /**
     * @return array<int, list<IntId>>
     *
     * @throws DatabaseExceptionInterface
     */
    public function getCurrentRelatedProducts(): array;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function findBestSellerLabelChanges(): BestSellerLabelChangesResult;

    /**
     * @return list<MarginTierAssignmentDTO>
     *
     * @throws DatabaseExceptionInterface
     */
    public function findMarginTierDrift(): array;

    /**
     * @return list<CreditTierLabelChangeDTO>
     *
     * @throws DatabaseExceptionInterface
     */
    public function findCreditTierChanges(): array;
}
