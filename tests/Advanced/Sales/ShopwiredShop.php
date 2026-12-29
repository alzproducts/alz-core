<?php

declare(strict_types=1);

namespace Tests\Advanced\Sales;

use App\Application\Contracts\Shopwired\PriceUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductFieldUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Application\Shopwired\PricingUpdate\Results\PriceUpdateClientResult;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\Enums\ProductUpdatableField;
use App\Domain\Catalog\Product\ValueObjects\PriceUpdateItemResult;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductFieldUpdate;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use Generator;
use LogicException;
use Override;

/**
 * ShopWired itself: the product customers buy, changed only by the calls it accepts.
 */
final class ShopwiredShop implements PriceUpdateClientInterface, ProductClientInterface, ProductFieldUpdateClientInterface, ProductUpdateClientInterface
{
    /** Whether the fault of the current step has happened. */
    public private(set) bool $hasFailed = false;

    /** alz-core then queues no check of the sale category, as it does not know the price changed. */
    public private(set) bool $hasLostPriceReply = false;

    private Fault $fault = Fault::None;

    private SaleSku $refusedSku = SaleSku::Parent;

    public function __construct(
        public private(set) ProductState $product,
    ) {}

    public function failWith(Fault $fault, SaleSku $refusedSku): void
    {
        $this->fault = $fault;
        $this->refusedSku = $refusedSku;
        $this->hasFailed = false;
    }

    public function recover(): void
    {
        $this->fault = Fault::None;
    }

    public function forgetLostPriceReply(): void
    {
        $this->hasLostPriceReply = false;
    }

    public function refusesEveryTry(): bool
    {
        return $this->fault === Fault::CategoriesRefusedOnEveryTry;
    }

    public function letADayPass(): void
    {
        $this->product = $this->product->aDayLater();
    }

    public function addCategory(int $categoryId): void
    {
        $this->product = $this->product->withCategories([...$this->product->categoryIds, $categoryId]);
    }

    #[Override]
    public function updatePrices(array $commands): PriceUpdateClientResult
    {
        if ($this->failsWith(Fault::PricesRefused)) {
            return new PriceUpdateClientResult([], [self::unavailable()]);
        }

        $results = \array_map($this->updatePrice(...), $commands);

        if ($this->failsWith(Fault::PriceReplyLost)) {
            $this->hasLostPriceReply = true;

            return new PriceUpdateClientResult([], [self::unavailable()]);
        }

        return new PriceUpdateClientResult($results);
    }

    #[Override]
    public function getProductById(int $id, bool $retry = true, bool $urgent = false): Product
    {
        return ProductShapes::product($this->product);
    }

    #[Override]
    public function update(int $productId, ProductFieldUpdate ...$updates): void
    {
        $this->failOn(Fault::CategoriesRefused);
        $this->failOn(Fault::CategoriesRefusedOnEveryTry);

        foreach ($updates as $update) {
            if ($update->field !== ProductUpdatableField::Categories || ! \is_array($update->value)) {
                throw new LogicException("A sale never writes the product's {$update->field->name}");
            }

            $this->product = $this->product->withCategories(\array_values(\array_filter($update->value, \is_int(...))));
        }

        $this->failOn(Fault::CategoryReplyLost);
    }

    #[Override]
    public function updateCustomFields(int $productId, array $customFields): void
    {
        $this->failOn(Fault::FieldsRefused);
        $this->product = $this->product->withCustomFields(
            \array_filter($customFields, static fn(mixed $value): bool => \is_string($value) || \is_int($value)),
        );
        $this->failOn(Fault::FieldReplyLost);
    }

    #[Override]
    public function updateComparePrice(int $productId, ?float $comparePrice): void
    {
        throw self::unused();
    }

    #[Override]
    public function updateFilters(int $productId, array $filters): void
    {
        throw self::unused();
    }

    #[Override]
    public function listAllProducts(): array
    {
        throw self::unused();
    }

    #[Override]
    public function iterateProductBatches(): Generator
    {
        throw self::unused();
    }

    #[Override]
    public function getAllProductIds(): array
    {
        throw self::unused();
    }

    private function updatePrice(UpdatePriceCommand $command): PriceUpdateItemResult
    {
        $sku = SaleSku::from($command->sku->value);
        if ($sku === $this->refusedSku && $this->failsWith(Fault::OnePriceRefused)) {
            return new PriceUpdateItemResult($command->sku, updated: false);
        }

        $this->product = $this->product->withPrice($sku, $command->price?->toGross(), $command->salePrice?->toGross());

        return new PriceUpdateItemResult($command->sku, updated: true);
    }

    /**
     * @throws ExternalServiceUnavailableException
     */
    private function failOn(Fault $fault): void
    {
        if ($this->failsWith($fault)) {
            throw self::unavailable();
        }
    }

    private function failsWith(Fault $fault): bool
    {
        $fails = $this->fault === $fault;
        $this->hasFailed = $this->hasFailed || $fails;

        return $fails;
    }

    private static function unavailable(): ExternalServiceUnavailableException
    {
        return new ExternalServiceUnavailableException('shopwired');
    }

    private static function unused(): LogicException
    {
        return new LogicException('Not part of a sale');
    }
}
