<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\Queries\ProductDetailQueryParams;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use Psr\Log\LoggerInterface;

final readonly class GetProductUseCase
{
    public function __construct(
        private ProductRepositoryInterface $productRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws ResourceNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseExceptionInterface
     * @throws RecordNotFoundException
     * @throws MissingRequiredDataException
     */
    public function execute(ProductDetailQueryParams $query): GetProductResult
    {
        $this->logger->info('Getting product', [
            'product_id' => $query->productId->value,
            'includes' => $query->includes,
        ]);

        $product = $this->productRepository->findProductView($query);

        $this->logger->info('Got product', [
            'product_id' => $query->productId->value,
            'title' => $product->title,
        ]);

        return new GetProductResult(
            product: $product,
            includes: $query->includes,
        );
    }
}
