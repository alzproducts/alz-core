<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Clients;

use App\Application\Contracts\Shopwired\ProductImageClientInterface;
use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use App\Infrastructure\Shopwired\Responses\ProductImageResponse;
use App\Infrastructure\Shopwired\ShopwiredResponseParserTrait;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * @see https://shopwired.readme.io/reference/createproductimage
 */
final readonly class ProductImageClient implements ProductImageClientInterface
{
    use ShopwiredResponseParserTrait;

    private const int DOWNLOAD_TIMEOUT_SECONDS = 20;

    private const string IMAGE_HOST = 'https://cdn.ecommercedns.uk/';

    /** The image host answers 403, not 404, for a file it does not have. */
    private const array NO_FILE_STATUSES = [403, 404];

    public function __construct(
        private ShopwiredTransportInterface $transport,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function add(IntId $productId, string $sourceUrl): ProductImage
    {
        // intentional: no retry, because a call that timed out may have added the image.
        $response = $this->transport->post("products/{$productId->value}/images", ['image' => $sourceUrl], retry: false);

        /** @var ProductImageResponse $image */
        $image = self::parseSingleResponse($response->json(), ProductImageResponse::class);

        return $image->toDomain();
    }

    /**
     * {@inheritDoc}
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     */
    public function update(IntId $productId, ProductImage $image): void
    {
        $this->transport->put(self::imageEndpoint($productId, $image->id), [
            'description' => $image->description ?? '',
            'sortOrder' => $image->sortOrder,
        ]);
    }

    /**
     * {@inheritDoc}
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function delete(IntId $productId, int $imageId): void
    {
        try {
            $this->transport->delete(self::imageEndpoint($productId, $imageId));
        } catch (ResourceNotAvailableException) {
            Log::info('ShopWired image was already deleted', ['product_id' => $productId->value, 'shopwired_image_id' => $imageId]);
        }
    }

    /**
     * {@inheritDoc}
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     */
    public function linkVariation(IntId $productId, IntId $variationId, int $position): void
    {
        $this->transport->put("products/{$productId->value}/variations/{$variationId->value}", ['image' => $position]);
    }

    /**
     * {@inheritDoc}
     *
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function download(ProductImage $image): string
    {
        $url = self::urlOnImageHost($image);

        try {
            // intentional: the file is on ShopWired's image host, outside the API's rate limit and sign-in.
            return Http::timeout(self::DOWNLOAD_TIMEOUT_SECONDS)->accept('image/jpeg')->get($url)->throw()->body();
        } catch (ConnectionException|RequestException $e) {
            if ($e instanceof RequestException && \in_array($e->response->status(), self::NO_FILE_STATUSES, true)) {
                throw new ResourceNotAvailableException(self::SERVICE_NAME, 'Image file', $image->id, previous: $e);
            }

            throw new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $e);
        }
    }

    /**
     * intentional: safe to request, because any other host is refused.
     *
     * @throws InvalidApiResponseException
     *
     * @psalm-taint-escape ssrf
     */
    private static function urlOnImageHost(ProductImage $image): string
    {
        if (! \str_starts_with($image->url, self::IMAGE_HOST)) {
            throw new InvalidApiResponseException(self::SERVICE_NAME, "Image {$image->id} is not on ShopWired's image host");
        }

        return $image->url;
    }

    private static function imageEndpoint(IntId $productId, int $imageId): string
    {
        return "products/{$productId->value}/images/{$imageId}";
    }
}
