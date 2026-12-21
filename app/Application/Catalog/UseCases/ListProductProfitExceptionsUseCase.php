<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\Queries\ProductProfitExceptionsQueryParams;
use App\Application\Catalog\Results\ProductProfitExceptionDTO;
use App\Application\Contracts\Catalog\ProductProfitExceptionQueryRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\PaginatedList;
use Psr\Log\LoggerInterface;

final readonly class ListProductProfitExceptionsUseCase
{
    public function __construct(
        private ProductProfitExceptionQueryRepositoryInterface $exceptions,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return PaginatedList<ProductProfitExceptionDTO>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(ProductProfitExceptionsQueryParams $params): PaginatedList
    {
        $this->logger->info('Listing product profit exceptions', [
            'from' => $params->placedOnLondonDaysInclusive->from->format('Y-m-d'),
            'to' => $params->placedOnLondonDaysInclusive->to->format('Y-m-d'),
            'payment_type' => $params->paymentType->value,
            'sku_count' => \count($params->skus),
            'page' => $params->pagination->page,
            'per_page' => $params->pagination->perPage,
        ]);

        $result = $this->exceptions->exceptions($params);

        $this->logger->info('Listed product profit exceptions', [
            'total' => $result->total,
            'returned' => \count($result->items),
        ]);

        return $result;
    }
}
