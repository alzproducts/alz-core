<?php

declare(strict_types=1);

namespace App\Infrastructure\ReviewsIo;

use App\Application\Contracts\ReviewsIoClientInterface;
use App\Domain\Catalog\Product\ValueObjects\ProductRating;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Infrastructure\ReviewsIo\Responses\RatingResponse;
use App\Infrastructure\ReviewsIo\Validation\ValidSku;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\DataCollection;
use Spatie\LaravelData\Exceptions\CannotCreateData;

/**
 * @see https://developer.reviews.io
 */
final readonly class ReviewsIoClient implements ReviewsIoClientInterface
{
    private const string SERVICE_NAME = 'Reviews.io';

    private const string ENDPOINT_RATING_BATCH = 'product/rating-batch';

    private const string HEALTH_CHECK_SKU = 'VERIFY-CONNECTIVITY-HEALTH-CHECK';

    public function __construct(
        private ReviewsIoHttpTransport $transport,
    ) {}

    /**
     * @throws AuthenticationExpiredException When credentials invalid/expired
     * @throws ExternalServiceUnavailableException When API unavailable or rate limited
     * @throws InvalidApiRequestException When request parameters are invalid
     * @throws ResourceNotFoundException When endpoint not found (404)
     */
    public function verifyConnectivity(): void
    {
        $this->transport->get(self::ENDPOINT_RATING_BATCH, [
            'sku' => self::HEALTH_CHECK_SKU,
        ]);
    }

    /**
     * @param string|array<string> $skus
     *
     * @return list<ProductRating>
     *
     * @throws AuthenticationExpiredException When credentials invalid/expired
     * @throws ExternalServiceUnavailableException When API unavailable or rate limited
     * @throws InvalidApiRequestException When request parameters are invalid
     * @throws InvalidApiResponseException When response structure is invalid
     * @throws ResourceNotFoundException When endpoint not found (404)
     * @throws RuntimeException When validator cananot be resolved (container misconfiguration)
     */
    public function getProductRatingBatch(array|string $skus): array
    {
        $validatedSkus = $this->validateSkus($skus);

        $response = $this->transport->get(self::ENDPOINT_RATING_BATCH, [
            'sku' => \implode(ReviewsIoConfig::SKU_DELIMITER, $validatedSkus),
        ]);

        $infraRatings = $this->parseArrayResponse($response->json(), RatingResponse::class);

        /** @var array<int, RatingResponse> $ratingsArray */
        $ratingsArray = $infraRatings->all();

        return self::mapToProductRatings($ratingsArray);
    }

    /**
     * @throws RuntimeException When validator cannot be resolved (container misconfiguration)
     */
    public function acceptsSku(string $sku): bool
    {
        return Validator::make(['sku' => $sku], ['sku' => self::skuRules()])->passes();
    }

    /**
     * @return list<mixed>
     */
    private static function skuRules(): array
    {
        return ['required', 'string', 'min:1', 'max:' . ReviewsIoConfig::MAX_SKU_LENGTH, new ValidSku()];
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, array<mixed>> $rules
     *
     * @return array<string, mixed>
     *
     * @throws InvalidApiRequestException When validation fails (pre-flight API request validation)
     * @throws RuntimeException When validator cannot be resolved (container misconfiguration)
     *
     * @noinspection PhpSameParameterValueInspection
     */
    private function validateInput(array $data, array $rules, string $inputDescription): array
    {
        try {
            /** @var array<string, mixed> */
            return Validator::make($data, $rules)->validate();
        } catch (ValidationException $e) {
            throw new InvalidApiRequestException(
                self::SERVICE_NAME,
                "Invalid {$inputDescription} provided: " . \implode(', ', \array_keys($e->errors())),
                $e,
            );
        }
    }

    /**
     * @param string|array<string> $skus
     *
     * @return array<string>
     *
     * @throws InvalidApiRequestException When SKUs are invalid
     * @throws RuntimeException When validator cannot be resolved (container misconfiguration)
     */
    private function validateSkus(array|string $skus): array
    {
        $skuArray = \is_array($skus) ? $skus : [$skus];

        $validated = $this->validateInput(
            ['skus' => $skuArray],
            [
                'skus' => ['required', 'array', 'min:1', 'max:' . ReviewsIoConfig::MAX_BATCH_SIZE],
                'skus.*' => self::skuRules(),
            ],
            'SKU(s)',
        );

        if (!\array_key_exists('skus', $validated)) {
            throw new LogicException('Validated data must contain skus key');
        }

        /** @var array<string> */
        return $validated['skus'];
    }

    /**
     * @template T of Data
     *
     * @param class-string<T> $dtoClass
     *
     * @return DataCollection<int|string, T>
     * @throws InvalidApiResponseException When response structure is invalid
     * @noinspection PhpSameParameterValueInspection
     */
    private function parseArrayResponse(mixed $data, string $dtoClass): DataCollection
    {
        if (!\is_array($data)) {
            self::logAndThrowInvalidResponse('Expected array response', $data);
        }

        try {
            return $dtoClass::collect($data, DataCollection::class);
        } /** @noinspection PhpRedundantCatchClauseInspection */ catch (CannotCreateData $e) {
            self::logAndThrowInvalidResponse('API returned invalid data structure', $data, $e);
        }
    }

    /**
     * @throws InvalidApiResponseException
     */
    private static function logAndThrowInvalidResponse(string $message, mixed $data, ?CannotCreateData $previous = null): never
    {
        self::logParsingFailure($previous?->getMessage() ?? $message, $data);

        throw new InvalidApiResponseException(
            serviceName: self::SERVICE_NAME,
            message: $message,
            previous: $previous,
        );
    }

    private static function logParsingFailure(string $error, mixed $data): void
    {
        Log::critical(self::SERVICE_NAME . ' API response validation failed', [
            'error' => $error,
            'raw_response' => $data,
        ]);
    }

    /**
     * @param array<int, RatingResponse> $ratings
     *
     * @return list<ProductRating>
     */
    private static function mapToProductRatings(array $ratings): array
    {
        return \array_values(\array_filter(
            \array_map(
                static function (RatingResponse $rating): ?ProductRating {
                    try {
                        return $rating->toDomain();
                    } catch (InvalidArgumentException) {
                        Log::warning(self::SERVICE_NAME . ' API returned invalid rating, skipping', [
                            'sku' => $rating->sku,
                            'average_rating' => $rating->averageRating,
                            'num_ratings' => $rating->numRatings,
                        ]);

                        return null;
                    }
                },
                $ratings,
            ),
        ));
    }
}
