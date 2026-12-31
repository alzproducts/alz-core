<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\ValueObjects\IntId;

interface ProductImageClientInterface
{
    /**
     * Adds the image as the product's last one. A failed call may still have added it, so it is never repeated here.
     *
     * @param string $sourceUrl Where ShopWired fetches the file from
     *
     * @throws InvalidApiRequestException When ShopWired refuses the image
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function add(IntId $productId, string $sourceUrl): ProductImage;

    /**
     * Sets the image's position and alt text.
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     */
    public function update(IntId $productId, ProductImage $image): void;

    /**
     * An image that is already gone counts as deleted.
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function delete(IntId $productId, int $imageId): void;

    /**
     * @param int $position One-based place of the image in the product's list
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     */
    public function linkVariation(IntId $productId, IntId $variationId, int $position): void;

    /**
     * @return string The bytes of the image file that ShopWired serves
     *
     * @throws ResourceNotAvailableException When ShopWired has no file for the image
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function download(ProductImage $image): string;
}
