<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Linnworks;

use App\Application\Contracts\Linnworks\InventoryUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Domain\Catalog\Product\Transformers\ProductRetailPricingTransformer;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Inventory\Enums\ExtendedPropertyName;
use App\Domain\Inventory\ValueObjects\ExtendedPropertyWrite;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\FailOnPermanentFailures;
use Webmozart\Assert\Assert;

final class UpdateLinnworksSellingPriceEpsJob extends AbstractJob
{
    public int $timeout = 110;

    public function __construct(
        public readonly IntId $productId,
        public readonly Sku $sku,
    ) {
        parent::__construct();
        $this->onQueue(QueueName::Bulk->value);
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::CurrentState;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        return [Vendor::Shopwired, Vendor::Linnworks];
    }

    /**
     * @throws ResourceNotAvailableException
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function handle(
        ProductClientInterface $productClient,
        InventoryUpdateClientInterface $inventoryUpdateClient,
    ): void {
        $product = $productClient->getProductById($this->productId->value, retry: false);
        $pricingMap = ProductRetailPricingTransformer::fromProduct($product);

        $pricing = $pricingMap[$this->sku->value] ?? null;
        Assert::notNull($pricing, "SKU {$this->sku->value} not found in product {$this->productId->value} pricing map");

        $effectivePrice = $pricing->effectivePrice();
        $gross = \number_format($effectivePrice->toGross(), 2, '.', '');
        $net = \number_format($effectivePrice->toNet(), 2, '.', '');

        $inventoryUpdateClient->setExtendedProperties($this->sku, [
            ExtendedPropertyWrite::create(ExtendedPropertyName::SellingPriceGross, $gross),
            ExtendedPropertyWrite::create(ExtendedPropertyName::SellingPriceNet, $net),
        ]);
    }

    /** @return list<object> */
    protected function outerMiddleware(): array
    {
        return [
            new FailOnPermanentFailures(),
        ];
    }
}
