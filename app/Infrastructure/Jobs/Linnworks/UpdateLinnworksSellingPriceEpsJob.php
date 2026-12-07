<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Linnworks;

use App\Application\Contracts\Linnworks\InventoryUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Transformers\ProductRetailPricingTransformer;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Inventory\Enums\ExtendedPropertyName;
use App\Domain\Inventory\ValueObjects\ExtendedPropertyWrite;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\FailOnPermanentFailures;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;
use DateTimeImmutable;
use Webmozart\Assert\Assert;

final class UpdateLinnworksSellingPriceEpsJob extends AbstractJob
{
    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [60, 300, 1200];

    public int $timeout = 60;

    public function __construct(
        public readonly IntId $productId,
        public readonly Sku $sku,
    ) {
        $this->onQueue(QueueName::Bulk->value);
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [
            ...parent::middleware(),
            new FailOnPermanentFailures(),
            ServiceCircuitBreaker::linnworks(),
            new HandleApiExceptions(),
        ];
    }

    public function retryUntil(): DateTimeImmutable
    {
        return \now()->addHours(2)->toDateTimeImmutable();
    }

    /**
     * @throws RecordNotFoundException
     * @throws ResourceNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseOperationFailedException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws MissingRequiredDataException
     * @throws DuplicateRecordException
     */
    public function handle(
        ProductRepositoryInterface $productRepo,
        InventoryUpdateClientInterface $inventoryUpdateClient,
    ): void {
        $product = $productRepo->getProduct($this->productId);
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
}
