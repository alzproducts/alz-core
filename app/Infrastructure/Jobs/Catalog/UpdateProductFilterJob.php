<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Catalog;

use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Domain\Catalog\Product\ValueObjects\FilterValueChange;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use JsonException;

final class UpdateProductFilterJob extends AbstractJob implements ShouldBeUnique
{
    private const int OVERLAP_RELEASE_SECONDS = 5;

    // intentional: outlives $timeout, so a crashed worker's lock frees itself without cutting a live job short.
    private const int OVERLAP_LOCK_EXPIRE_SECONDS = 120;

    public int $timeout = 60;

    public int $uniqueFor = 14_400;

    /**
     * @param list<string>|FilterValueChange|null $filterValues
     */
    public function __construct(
        public readonly IntId $productId,
        public readonly int $optionNo,
        public readonly array|FilterValueChange|null $filterValues,
    ) {
        parent::__construct();
        $this->onQueue(QueueName::Bulk->value);
    }

    /**
     * intentional: includes the values, so a changed value is still queued behind an older one.
     *
     * @throws JsonException
     */
    public function uniqueId(): string
    {
        return $this->productId->value . ':' . $this->optionNo . ':' . \json_encode($this->filterValues, JSON_THROW_ON_ERROR);
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Change;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        return [Vendor::Shopwired];
    }

    /**
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function handle(ProductUpdateClientInterface $updateClient): void
    {
        $updateClient->updateFilters(
            $this->productId->value,
            [$this->optionNo => $this->filterValues],
        );
    }

    /** @return list<object> */
    protected function outerMiddleware(): array
    {
        return [
            // intentional: ShopWired takes the whole filter map, so another slot's job must not write between this read and write.
            new WithoutOverlapping((string) $this->productId->value)
                ->releaseAfter(self::OVERLAP_RELEASE_SECONDS)
                ->expireAfter(self::OVERLAP_LOCK_EXPIRE_SECONDS),
        ];
    }

    /** @return list<object> */
    protected function innerMiddleware(): array
    {
        return [
            ServiceRateLimiter::shopwiredApiBulk(),
        ];
    }
}
