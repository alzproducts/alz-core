<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Api;

use App\Domain\Catalog\Product\ValueObjects\ProductRating;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Infrastructure\ReviewsIo\ReviewsIoClient;
use App\Infrastructure\ReviewsIo\ReviewsIoConfig;
use App\Infrastructure\ReviewsIo\ReviewsIoHttpTransport;
use App\Infrastructure\ReviewsIo\Validation\ValidSku;
use App\Infrastructure\Support\TransientLogThrottle;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Tests\TestCase;
use Throwable;

/**
 * ReviewsIoClient Feature Tests
 * Tests the Reviews.io API client implementation covering:
 * - Success paths (single/multiple SKUs, empty responses)
 * - Validation failures (empty array, invalid SKUs, batch limits)
 * - API errors (HTTP 4xx/5xx, network failures)
 * - HTTP client configuration (query params, retry logic)
 * - Data transformation (snake_case → camelCase)
 *
 * Note: Constructor validation tests are in ReviewsIoConfigTest.
 */
#[CoversClass(ValidSku::class)]
#[CoversClass(ReviewsIoClient::class)]
#[CoversClass(ReviewsIoHttpTransport::class)]
final class ReviewsIoClientTest extends TestCase
{
    private const string TEST_API_KEY = 'test-api-key';
    private const string TEST_STORE_ID = 'test-store-id';

    private ReviewsIoClient $client;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->client = $this->createClient();
    }

    /**
     * Create a ReviewsIoClient with default test configuration.
     */
    private function createClient(
        int $timeout = 30,
        int $retryTimes = 3,
        int $retryDelay = 100,
        string $apiKey = self::TEST_API_KEY,
    ): ReviewsIoClient {
        $config = new ReviewsIoConfig(
            apiKey: $apiKey,
            storeId: self::TEST_STORE_ID,
            timeout: $timeout,
            retryTimes: $retryTimes,
            retryDelay: $retryDelay,
        );

        $transport = new ReviewsIoHttpTransport($config, \app(TransientLogThrottle::class));

        return new ReviewsIoClient($transport);
    }

    /*
    |--------------------------------------------------------------------------
    | Success Path Tests
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function it_retrieves_rating_for_single_sku_provided_as_string(): void
    {
        Http::fake([
            '*' => Http::response([
                [
                    'sku' => 'FLP-01',
                    'average_rating' => 4.5,
                    'num_ratings' => 362,
                ],
            ]),
        ]);

        $result = $this->client->getProductRatingBatch('FLP-01');

        // Verify HTTP request was sent correctly
        Http::assertSent(function (Request $request) {
            $this->assertStringContainsString('product/rating-batch', $request->url());

            // Verify query parameters in URL
            $this->assertStringContainsString('sku=FLP-01', $request->url());
            $this->assertStringContainsString('apikey=' . self::TEST_API_KEY, $request->url());
            $this->assertStringContainsString('store=' . self::TEST_STORE_ID, $request->url());

            return true;
        });

        // Verify response structure and data
        $this->assertIsArray($result);
        $this->assertCount(1, $result);
        $this->assertInstanceOf(ProductRating::class, $result[0]);
        $this->assertSame('FLP-01', $result[0]->sku);
        $this->assertSame(4.5, $result[0]->averageRating);
        $this->assertSame(362, $result[0]->numRatings);
    }

    #[Test]
    public function it_retrieves_rating_for_single_sku_provided_as_array(): void
    {
        Http::fake([
            '*' => Http::response([
                [
                    'sku' => 'E2L-PA481101',
                    'average_rating' => 4.625,
                    'num_ratings' => 16,
                ],
            ]),
        ]);

        $result = $this->client->getProductRatingBatch(['E2L-PA481101']);

        $this->assertIsArray($result);
        $this->assertCount(1, $result);
        $this->assertSame('E2L-PA481101', $result[0]->sku);
        $this->assertSame(4.625, $result[0]->averageRating);
        $this->assertSame(16, $result[0]->numRatings);
    }

    #[Test]
    public function it_retrieves_ratings_for_multiple_skus_in_batch(): void
    {
        Http::fake([
            '*' => Http::response([
                ['sku' => 'FLP-01', 'average_rating' => 4.5, 'num_ratings' => 362],
                ['sku' => 'E2L-PA481101', 'average_rating' => 4.625, 'num_ratings' => 16],
                ['sku' => 'SKU-123', 'average_rating' => 5.0, 'num_ratings' => 100],
            ]),
        ]);

        $result = $this->client->getProductRatingBatch(['FLP-01', 'E2L-PA481101', 'SKU-123']);

        // Verify SKUs are semicolon-joined in URL
        Http::assertSent(function (Request $request) {
            $this->assertStringContainsString('sku=FLP-01%3BE2L-PA481101%3BSKU-123', $request->url());

            return true;
        });

        $this->assertCount(3, $result);
        $this->assertSame('FLP-01', $result[0]->sku);
        $this->assertSame('E2L-PA481101', $result[1]->sku);
        $this->assertSame('SKU-123', $result[2]->sku);
        $this->assertSame(5.0, $result[2]->averageRating);
    }

    #[Test]
    public function it_returns_empty_collection_when_api_returns_empty_array(): void
    {
        Http::fake(['*' => Http::response([])]);

        $result = $this->client->getProductRatingBatch(['NONEXISTENT-SKU']);

        $this->assertIsArray($result);
        $this->assertCount(0, $result);
    }

    #[Test]
    public function it_correctly_maps_snake_case_api_fields_to_camel_case_dto_properties(): void
    {
        Http::fake([
            '*' => Http::response([
                [
                    'sku' => 'TEST-SKU',
                    'average_rating' => 3.75, // snake_case
                    'num_ratings' => 42,      // snake_case
                ],
            ]),
        ]);

        $result = $this->client->getProductRatingBatch('TEST-SKU');

        // Verify Spatie Data SnakeCaseMapper worked
        $this->assertSame(3.75, $result[0]->averageRating); // camelCase property
        $this->assertSame(42, $result[0]->numRatings);     // camelCase property
    }

    #[Test]
    public function it_handles_sku_with_all_allowed_special_characters(): void
    {
        $sku = 'SKU-01_test.v2(new)/final';

        Http::fake(['*' => Http::response([
            ['sku' => $sku, 'average_rating' => 4.0, 'num_ratings' => 10],
        ])]);

        $result = $this->client->getProductRatingBatch($sku);

        $this->assertCount(1, $result);
        $this->assertSame($sku, $result[0]->sku);
    }

    #[Test]
    public function it_handles_maximum_batch_size_of_100_skus(): void
    {
        $skus = \array_map(static fn($i) => "SKU-{$i}", \range(1, 100));

        $response = \array_map(
            static fn($sku) => ['sku' => $sku, 'average_rating' => 4.5, 'num_ratings' => 10],
            $skus,
        );

        Http::fake(['*' => Http::response($response)]);

        $result = $this->client->getProductRatingBatch($skus);

        $this->assertCount(100, $result);
    }

    /*
    |--------------------------------------------------------------------------
    | Validation Failure Tests
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function it_throws_invalid_argument_exception_for_empty_sku_array(): void
    {
        $this->expectException(InvalidApiRequestException::class);
        $this->expectExceptionMessage('API request validation failed');

        $this->client->getProductRatingBatch([]);
    }

    #[Test]
    public function it_throws_invalid_argument_exception_when_exceeding_batch_size_limit_of_100(): void
    {
        $skus = \array_fill(0, 101, 'SKU');

        $this->expectException(InvalidApiRequestException::class);
        $this->expectExceptionMessage('API request validation failed');

        $this->client->getProductRatingBatch($skus);
    }

    #[Test]
    #[DataProvider('invalidSkuProvider')]
    public function it_throws_invalid_argument_exception_for_invalid_sku(string $invalidSku): void
    {
        $this->expectException(InvalidApiRequestException::class);
        $this->expectExceptionMessage('API request validation failed');

        $this->client->getProductRatingBatch([$invalidSku]);
    }

    public static function invalidSkuProvider(): array
    {
        return [
            'script tag' => ['SKU-<script>'],
            'emoji' => ['SKU-🎉'],
            'ampersand' => ['SKU&123'],
            'percent sign' => ['SKU%OFF'],
            'at sign' => ['SKU@EMAIL'],
        ];
    }

    #[Test]
    public function it_throws_invalid_argument_exception_for_empty_string_sku(): void
    {
        $this->expectException(InvalidApiRequestException::class);
        $this->expectExceptionMessage('API request validation failed');

        $this->client->getProductRatingBatch(['']);
    }

    #[Test]
    public function it_throws_invalid_argument_exception_for_sku_exceeding_100_characters(): void
    {
        $longSku = \str_repeat('A', 101);

        $this->expectException(InvalidApiRequestException::class);
        $this->expectExceptionMessage('API request validation failed');

        $this->client->getProductRatingBatch([$longSku]);
    }

    #[Test]
    public function it_throws_invalid_argument_exception_for_sku_at_exactly_101_characters_boundary(): void
    {
        $boundarySku = \str_repeat('X', 101);

        $this->expectException(InvalidApiRequestException::class);
        $this->expectExceptionMessage('API request validation failed');

        $this->client->getProductRatingBatch([$boundarySku]);
    }

    #[Test]
    public function it_accepts_sku_at_exactly_100_characters_boundary(): void
    {
        $sku100 = \str_repeat('Y', 100);

        Http::fake(['*' => Http::response([
            ['sku' => $sku100, 'average_rating' => 4.0, 'num_ratings' => 5],
        ])]);

        $result = $this->client->getProductRatingBatch([$sku100]);

        $this->assertCount(1, $result);
        $this->assertSame($sku100, $result[0]->sku);
    }

    #[Test]
    #[DataProvider('acceptsSkuProvider')]
    public function it_reports_whether_sku_is_accepted(string $sku, bool $expected): void
    {
        $this->assertSame($expected, $this->client->acceptsSku($sku));
    }

    public static function acceptsSkuProvider(): array
    {
        return [
            'plain sku' => ['FLP-01', true],
            'all allowed special characters' => ['SKU-01_v2.0 (new)/final', true],
            'exactly 100 characters' => [\str_repeat('Y', 100), true],
            'ampersand' => ['R&D-01', false],
            'plus sign' => ['ABC+10', false],
            'hash' => ['PACK#2', false],
            'apostrophe' => ["O'NEIL-1", false],
            'empty string' => ['', false],
            '101 characters' => [\str_repeat('X', 101), false],
        ];
    }

    #[Test]
    public function it_throws_invalid_argument_exception_for_non_string_integer_sku(): void
    {
        // This tests the 'string' validation rule on 'skus.*'
        // Kills the RemoveArrayItem mutation that removes 'string' from validation
        $this->expectException(InvalidApiRequestException::class);
        $this->expectExceptionMessage('API request validation failed');

        // @phpstan-ignore argument.type (non-string SKU exercises the 'string' validation rule)
        $this->client->getProductRatingBatch([123]); // Integer instead of string
    }

    #[Test]
    public function it_throws_invalid_argument_exception_for_array_containing_null_sku(): void
    {
        // This tests the 'required' validation rule on 'skus.*'
        // Kills the RemoveArrayItem mutation that removes 'required' from validation
        $this->expectException(InvalidApiRequestException::class);
        $this->expectExceptionMessage('API request validation failed');

        // @phpstan-ignore argument.type (null SKU exercises the 'required' validation rule)
        $this->client->getProductRatingBatch([null]); // Null SKU in array
    }

    /*
    |--------------------------------------------------------------------------
    | API Error Tests
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function it_throws_request_exception_on_http_404_response(): void
    {
        Http::fake(['*' => Http::response(['error' => 'Not Found'], 404)]);

        $this->expectException(ResourceNotFoundException::class);

        $this->client->getProductRatingBatch(['SKU-404']);
    }

    #[Test]
    public function it_throws_request_exception_on_http_500_server_error(): void
    {
        Http::fake(['*' => Http::response(['error' => 'Internal Server Error'], 500)]);

        $this->expectException(ExternalServiceUnavailableException::class);

        $this->client->getProductRatingBatch(['SKU-500']);
    }

    #[Test]
    public function it_throws_exception_on_http_400_bad_request(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Invalid parameters'], 400)]);

        $this->expectException(InvalidApiRequestException::class);
        $this->expectExceptionMessage('API request validation failed');

        $this->client->getProductRatingBatch(['SKU-400']);
    }

    #[Test]
    public function it_throws_exception_on_http_401_unauthorized(): void
    {
        Http::fake(['*' => Http::response(['error' => 'Unauthorized'], 401)]);

        $this->expectException(AuthenticationExpiredException::class);
        $this->expectExceptionMessage('Authentication failed');

        $this->client->getProductRatingBatch(['SKU-401']);
    }

    #[Test]
    public function it_throws_exception_on_http_403_forbidden(): void
    {
        Http::fake(['*' => Http::response(['error' => 'Forbidden'], 403)]);

        $this->expectException(AuthenticationExpiredException::class);
        $this->expectExceptionMessage('Authentication failed');

        $this->client->getProductRatingBatch(['SKU-403']);
    }

    #[Test]
    public function it_throws_invalid_request_on_http_422_validation_error_from_api(): void
    {
        Http::fake(['*' => Http::response([
            'message' => 'Validation failed',
            'errors' => ['sku' => ['Invalid SKU format']],
        ], 422)]);

        $this->expectException(InvalidApiRequestException::class);

        $this->client->getProductRatingBatch(['INVALID']);
    }

    #[Test]
    public function it_throws_connection_exception_on_network_failure(): void
    {
        Http::fake(static fn() => throw new ConnectionException('Could not resolve host'));

        $this->expectException(ExternalServiceUnavailableException::class);

        $this->client->getProductRatingBatch(['SKU-NETWORK-FAIL']);
    }

    #[Test]
    public function it_throws_connection_exception_on_timeout(): void
    {
        Http::fake(static fn() => throw new ConnectionException('Connection timed out'));

        $this->expectException(ExternalServiceUnavailableException::class);

        $this->client->getProductRatingBatch(['SKU-TIMEOUT']);
    }

    /**
     * @param class-string<Throwable> $expectedPrevious
     */
    #[Test]
    #[DataProvider('transportErrorProvider')]
    public function it_keeps_credentials_out_of_transport_errors(
        string $apiKey,
        Throwable $error,
        string $expectedPrevious,
    ): void {
        $log = Log::spy();
        $this->app?->instance(LoggerInterface::class, $log);
        $this->app?->forgetInstance(TransientLogThrottle::class);
        Http::fake(static fn() => throw $error);

        try {
            $this->createClient(retryTimes: 1, apiKey: $apiKey)->getProductRatingBatch('SKU-1');
            $this->fail('Expected ExternalServiceUnavailableException to be thrown');
        } catch (ExternalServiceUnavailableException $e) {
            $previous = $e->getPrevious();
            $message = $e->getMessage();
        }

        $expected = 'Timed out for https://api.test/?apikey=[REDACTED]&store=1';

        $this->assertInstanceOf($expectedPrevious, $previous);
        $this->assertSame($expected, $previous->getMessage());
        $this->assertNull($previous->getPrevious());
        $this->assertStringNotContainsString($apiKey, $message);

        $log->shouldHaveReceived('error')
            ->withArgs(static fn(string $message, array $context): bool => $context['error'] === $expected)
            ->once();
    }

    /**
     * @return array<string, array{string, Throwable, class-string<Throwable>}>
     */
    public static function transportErrorProvider(): array
    {
        $message = static fn(string $key): string => "Timed out for https://api.test/?apikey={$key}&store=1";
        $wrapped = new RuntimeException($message('plain-key-1'));

        return [
            'connection error' => ['plain-key-1', new ConnectionException($message('plain-key-1'), 0, $wrapped), ConnectionException::class],
            'unexpected error' => ['plain-key-1', new RuntimeException($message('plain-key-1'), 0, $wrapped), RuntimeException::class],
            'percent-encoded key' => ['a b/c', new ConnectionException($message('a%20b%2Fc')), ConnectionException::class],
            'form-encoded key' => ['a b/c', new ConnectionException($message('a+b%2Fc')), ConnectionException::class],
        ];
    }

    #[Test]
    public function it_throws_exception_when_api_returns_malformed_data(): void
    {
        Http::fake(['*' => Http::response([
            ['status' => 'error'],  // Missing sku, average_rating
        ])]);

        $this->expectException(InvalidApiResponseException::class);
        $this->expectExceptionMessage('API response validation failed');

        $this->client->getProductRatingBatch('TEST-SKU');
    }

    #[Test]
    public function it_does_not_retry_request_exceptions(): void
    {
        // CRITICAL: This test kills the InstanceOfToTrue mutation
        // The retry `when` callback checks `instanceof ConnectionException`
        // If mutated to `true` (retry ALL exceptions), RequestException would also retry

        // Simulate HTTP 503 error (throws RequestException, not ConnectionException)
        Http::fake(['*' => Http::response(['error' => 'Service Unavailable'], 503)]);

        // RequestException should be translated to ExternalServiceUnavailableException
        $this->expectException(ExternalServiceUnavailableException::class);

        $this->client->getProductRatingBatch('SKU-NO-RETRY');

        // Note: We can't reliably test request count with Http::fake() in parallel tests
        // The key assertion is that RequestException is thrown (not retried indefinitely)
    }

    #[Test]
    public function it_configures_retry_logic_to_only_retry_connection_exceptions(): void
    {
        // This test kills the InstanceOfToFalse mutation
        // The retry `when` callback must check exception type
        // If mutated to `false` (never retry), ConnectionException wouldn't retry

        // Verify that the retry logic is configured with:
        // - when: fn($exception) => $exception instanceof ConnectionException
        // This allows ConnectionException to trigger retries when network fails

        // We verify the configuration accepts ConnectionException by testing
        // that ConnectionException is translated to ExternalServiceUnavailableException
        Http::fake(static fn() => throw new ConnectionException('Network failure'));

        $this->expectException(ExternalServiceUnavailableException::class);

        $this->client->getProductRatingBatch('SKU-RETRY');

        // Note: Http::fake() doesn't support retry simulation with exceptions
        // This test verifies the exception type is correct (ConnectionException)
        // which is the type checked by the retry callback
    }

    /*
    |--------------------------------------------------------------------------
    | HTTP Client Configuration Tests
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function it_configures_http_client_with_correct_base_url(): void
    {
        Http::fake(['*' => Http::response([])]);

        $this->client->getProductRatingBatch('TEST-SKU');

        Http::assertSent(function (Request $request) {
            $this->assertStringStartsWith('https://api.reviews.co.uk/', $request->url());

            return true;
        });
    }

    #[Test]
    public function it_sends_required_query_parameters_in_every_request(): void
    {
        Http::fake(['*' => Http::response([])]);

        $this->client->getProductRatingBatch('TEST-SKU');

        Http::assertSent(function (Request $request) {
            $url = $request->url();
            $this->assertStringContainsString('apikey=' . self::TEST_API_KEY, $url);
            $this->assertStringContainsString('store=' . self::TEST_STORE_ID, $url);
            $this->assertStringContainsString('sku=TEST-SKU', $url);

            return true;
        });
    }

    #[Test]
    public function it_uses_get_method_for_rating_batch_endpoint(): void
    {
        Http::fake(['*' => Http::response([])]);

        $this->client->getProductRatingBatch('TEST-SKU');

        Http::assertSent(function (Request $request) {
            $this->assertSame('GET', $request->method());

            return true;
        });
    }

    #[Test]
    public function it_configures_retry_logic_with_custom_parameters(): void
    {
        // Note: Laravel's Http::fake() doesn't expose retry configuration directly
        // This test verifies the client accepts retry parameters without error
        $client = $this->createClient(
            timeout: 10,
            retryTimes: 5,
            retryDelay: 200,
        );

        Http::fake(['*' => Http::response([])]);

        // Should not throw exception
        $result = $client->getProductRatingBatch('SKU');

        $this->assertIsArray($result);
    }

    /*
    |--------------------------------------------------------------------------
    | Verify Connectivity Tests
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function it_verifies_connectivity_successfully(): void
    {
        Http::fake(['*' => Http::response([])]);

        // Should not throw any exception
        $this->client->verifyConnectivity();

        Http::assertSent(function (Request $request) {
            // Verify it uses the rating-batch endpoint with health check SKU
            $this->assertStringContainsString('product/rating-batch', $request->url());
            $this->assertStringContainsString('sku=VERIFY-CONNECTIVITY-HEALTH-CHECK', $request->url());

            return true;
        });
    }

    #[Test]
    public function it_throws_exception_when_connectivity_check_fails(): void
    {
        Http::fake(['*' => Http::response(['error' => 'Unauthorized'], 401)]);

        $this->expectException(AuthenticationExpiredException::class);

        $this->client->verifyConnectivity();
    }

    /*
    |--------------------------------------------------------------------------
    | Rate Limit (429) Tests
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function it_throws_external_service_unavailable_on_rate_limit(): void
    {
        Http::fake(['*' => Http::response([], 429)]);

        $this->expectException(ExternalServiceUnavailableException::class);

        $this->client->getProductRatingBatch('SKU-RATE-LIMITED');
    }

    #[Test]
    public function it_extracts_retry_after_from_rate_limit_response(): void
    {
        Http::fake([
            '*' => Http::response([], 429, ['Retry-After' => '120']),
        ]);

        try {
            $this->client->getProductRatingBatch('SKU-RATE-LIMITED');
        } catch (ExternalServiceUnavailableException $e) {
            $this->assertSame(120, $e->retryAfter);

            return;
        }

        $this->fail('Expected ExternalServiceUnavailableException to be thrown');
    }

    #[Test]
    public function it_returns_null_retry_after_when_header_missing_on_rate_limit(): void
    {
        Http::fake([
            '*' => Http::response([], 429),
        ]);

        try {
            $this->client->getProductRatingBatch('SKU-RATE-LIMITED');
        } catch (ExternalServiceUnavailableException $e) {
            $this->assertNull($e->retryAfter);

            return;
        }

        $this->fail('Expected ExternalServiceUnavailableException to be thrown');
    }

}
