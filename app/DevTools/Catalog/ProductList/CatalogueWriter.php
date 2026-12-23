<?php

declare(strict_types=1);

namespace App\DevTools\Catalog\ProductList;

use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Shopwired\Models\CategoryModel;
use App\Infrastructure\Shopwired\Repositories\EloquentCategoryRepository;
use App\Infrastructure\Shopwired\Repositories\EloquentProductRepository;
use RuntimeException;

final class CatalogueWriter
{
    /** @var list<int> */
    private array $productIds = [];

    private int $nextWebhookIndex = 0;

    public function __construct(
        private readonly EloquentProductRepository $products,
        private readonly EloquentCategoryRepository $categories,
    ) {}

    /**
     * @throws RuntimeException
     * @throws DatabaseExceptionInterface
     */
    public function captureBaseline(): void
    {
        $this->productIds = $this->products->getAllExternalIds();
        \sort($this->productIds);
        $this->nextWebhookIndex = 0;
    }

    /**
     * @throws RuntimeException
     * @throws DatabaseExceptionInterface
     */
    public function webhookUpsert(): void
    {
        $productId = $this->productIds === [] ? null : ($this->productIds[$this->nextWebhookIndex % \count($this->productIds)] ?? null);
        $this->nextWebhookIndex++;

        if ($productId !== null) {
            $this->products->saveFromWebhook($this->products->getProduct(IntId::from($productId)), ['variations']);
        }
    }

    /**
     * @throws RuntimeException
     * @throws DatabaseExceptionInterface
     */
    public function categoryWebhook(): void
    {
        $category = CategoryModel::query()
            ->where('external_id', ProductListRequestShapes::FILTERED_CATEGORY_ID)
            ->firstOrFail()
            ->toDomain();

        $this->categories->saveFromWebhook($category);
    }

    /**
     * @return list<Product>
     *
     * @throws RuntimeException
     * @throws DatabaseExceptionInterface
     */
    public function loadCatalogue(): array
    {
        return \array_map(fn(int $productId): Product => $this->products->getProduct(IntId::from($productId)), $this->productIds);
    }

    /**
     * @param list<Product> $catalogue
     *
     * @throws RuntimeException
     * @throws DatabaseExceptionInterface
     */
    public function replaceVariations(array $catalogue): void
    {
        foreach ($catalogue as $product) {
            $this->products->save($product);
        }
    }
}
