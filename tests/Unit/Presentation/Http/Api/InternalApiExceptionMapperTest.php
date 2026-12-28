<?php

declare(strict_types=1);

namespace Tests\Unit\Presentation\Http\Api;

use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Exceptions\ProductSettingsNotApplicableException;
use App\Domain\Exceptions\AbstractDomainException;
use App\Domain\Exceptions\Api\DatabaseUnavailableException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\PermanentApiFailure;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\InvalidSkuException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\Infrastructure\LockAcquisitionException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Presentation\Http\Api\InternalApiExceptionMapper;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Spatie\LaravelData\Exceptions\CannotCastDate;
use Spatie\LaravelData\Exceptions\CannotCreateData;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

#[CoversClass(InternalApiExceptionMapper::class)]
final class InternalApiExceptionMapperTest extends TestCase
{
    #[Test]
    public function render_returns_null_for_non_json_request(): void
    {
        $request = Request::create('/api/products', 'GET');
        $exception = new RuntimeException('Something broke');

        $result = InternalApiExceptionMapper::render($exception, $request);

        $this->assertNull($result);
    }

    #[Test]
    public function render_returns_null_for_non_api_json_request(): void
    {
        $request = Request::create('/horizon/api/stats', 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
        $exception = new HttpException(401, 'Unauthorized');

        $result = InternalApiExceptionMapper::render($exception, $request);

        $this->assertNull($result);
    }

    #[Test]
    public function render_maps_validation_failed_exception_to_422(): void
    {
        $exception = new ValidationFailedException('Name is required');
        $request = $this->jsonRequest();

        $response = InternalApiExceptionMapper::render($exception, $request);

        $this->assertNotNull($response);
        $this->assertSame(422, $response->getStatusCode());
        $body = $response->getData(assoc: true);
        $this->assertSame('validation_error', $body['error']['type']);
        $this->assertSame('Name is required', $body['error']['message']);
    }

    #[Test]
    public function render_includes_context_in_errors_for_validation_failed_exception(): void
    {
        $context = ['name' => ['Name is required.']];
        $exception = new ValidationFailedException('Validation failed', $context);
        $request = $this->jsonRequest();

        $response = InternalApiExceptionMapper::render($exception, $request);

        $this->assertNotNull($response);
        $body = $response->getData(assoc: true);
        $this->assertSame($context, $body['error']['errors']);
    }

    #[Test]
    public function render_maps_invalid_sku_exception_to_422(): void
    {
        $exception = InvalidSkuException::empty();
        $request = $this->jsonRequest();

        $response = InternalApiExceptionMapper::render($exception, $request);

        $this->assertNotNull($response);
        $this->assertSame(422, $response->getStatusCode());
        $body = $response->getData(assoc: true);
        $this->assertSame('validation_error', $body['error']['type']);
        $this->assertSame('Invalid SKU', $body['error']['message']);
    }

    #[Test]
    public function render_maps_resource_not_found_exception_to_404(): void
    {
        $exception = new ResourceNotFoundException('shopwired', 'Product', 42);
        $request = $this->jsonRequest();

        $response = InternalApiExceptionMapper::render($exception, $request);

        $this->assertNotNull($response);
        $this->assertSame(404, $response->getStatusCode());
        $body = $response->getData(assoc: true);
        $this->assertSame('not_found', $body['error']['type']);
    }

    #[Test]
    public function render_maps_record_not_found_exception_to_404(): void
    {
        $exception = new RecordNotFoundException('Product', 42);
        $request = $this->jsonRequest();

        $response = InternalApiExceptionMapper::render($exception, $request);

        $this->assertNotNull($response);
        $this->assertSame(404, $response->getStatusCode());
        $body = $response->getData(assoc: true);
        $this->assertSame('not_found', $body['error']['type']);
        $this->assertSame('Record not found in database', $body['error']['message']);
    }

    #[Test]
    public function render_maps_duplicate_record_exception_to_409_with_fixed_message(): void
    {
        $exception = new DuplicateRecordException('products', 'products_sku_unique');
        $request = $this->jsonRequest();

        $response = InternalApiExceptionMapper::render($exception, $request);

        $this->assertNotNull($response);
        $this->assertSame(409, $response->getStatusCode());
        $body = $response->getData(assoc: true);
        $this->assertSame('conflict', $body['error']['type']);
        $this->assertSame('A conflicting record already exists.', $body['error']['message']);
    }

    /**
     * @return iterable<string, array{DatabaseExceptionInterface, int}>
     */
    public static function databaseFailures(): iterable
    {
        yield 'outage' => [new DatabaseUnavailableException(retryAfter: 30), 503];
        yield 'duplicate' => [new DuplicateRecordException('products', 'products_sku_unique'), 409];
        yield 'any other failure' => [new DatabaseOperationFailedException('query', 'syntax error'), 500];
    }

    #[Test]
    #[DataProvider('databaseFailures')]
    public function database_failures_keep_their_status_codes(DatabaseExceptionInterface $exception, int $status): void
    {
        $this->assertSame($status, InternalApiExceptionMapper::render($exception, $this->jsonRequest())?->getStatusCode());
    }

    #[Test]
    public function render_maps_transient_api_failure_to_503_with_fixed_message(): void
    {
        $exception = new ExternalServiceUnavailableException('shopwired');
        $request = $this->jsonRequest();

        $response = InternalApiExceptionMapper::render($exception, $request);

        $this->assertNotNull($response);
        $this->assertSame(503, $response->getStatusCode());
        $body = $response->getData(assoc: true);
        $this->assertSame('service_unavailable', $body['error']['type']);
        $this->assertSame('The service is temporarily unavailable. Please try again shortly.', $body['error']['message']);
    }

    #[Test]
    public function render_maps_lock_acquisition_exception_to_503_with_fixed_message(): void
    {
        $exception = new LockAcquisitionException('sku-generator', 5);
        $request = $this->jsonRequest();

        $response = InternalApiExceptionMapper::render($exception, $request);

        $this->assertNotNull($response);
        $this->assertSame(503, $response->getStatusCode());
        $body = $response->getData(assoc: true);
        $this->assertSame('service_unavailable', $body['error']['type']);
        $this->assertSame('The service is temporarily unavailable. Please try again shortly.', $body['error']['message']);
    }

    #[Test]
    public function render_maps_resource_not_found_permanent_api_failure_to_404(): void
    {
        $exception = new ResourceNotFoundException('shopwired', 'Order', 99);
        $request = $this->jsonRequest();

        $response = InternalApiExceptionMapper::render($exception, $request);

        $this->assertNotNull($response);
        $this->assertSame(404, $response->getStatusCode());
        $body = $response->getData(assoc: true);
        $this->assertSame('not_found', $body['error']['type']);
    }

    #[Test]
    public function render_maps_generic_domain_exception_to_500_with_exception_message(): void
    {
        $exception = new class ('Business rule violated') extends AbstractDomainException {};
        $request = $this->jsonRequest();

        $response = InternalApiExceptionMapper::render($exception, $request);

        $this->assertNotNull($response);
        $this->assertSame(500, $response->getStatusCode());
        $body = $response->getData(assoc: true);
        $this->assertSame('server_error', $body['error']['type']);
        $this->assertSame('Business rule violated', $body['error']['message']);
    }

    #[Test]
    public function render_maps_laravel_validation_exception_to_422_with_errors(): void
    {
        $validator = Validator::make(
            ['name' => ''],
            ['name' => 'required'],
        );
        $exception = new ValidationException($validator);
        $request = $this->jsonRequest();

        $response = InternalApiExceptionMapper::render($exception, $request);

        $this->assertNotNull($response);
        $this->assertSame(422, $response->getStatusCode());
        $body = $response->getData(assoc: true);
        $this->assertSame('validation_error', $body['error']['type']);
        $this->assertArrayHasKey('errors', $body['error']);
    }

    #[Test]
    public function render_maps_not_found_http_exception_to_404(): void
    {
        $exception = new NotFoundHttpException('Route not found');
        $request = $this->jsonRequest();

        $response = InternalApiExceptionMapper::render($exception, $request);

        $this->assertNotNull($response);
        $this->assertSame(404, $response->getStatusCode());
        $body = $response->getData(assoc: true);
        $this->assertSame('not_found', $body['error']['type']);
        $this->assertSame('Route not found', $body['error']['message']);
    }

    #[Test]
    public function render_maps_method_not_allowed_http_exception_to_405(): void
    {
        $exception = new MethodNotAllowedHttpException(['GET'], 'Method not allowed');
        $request = $this->jsonRequest();

        $response = InternalApiExceptionMapper::render($exception, $request);

        $this->assertNotNull($response);
        $this->assertSame(405, $response->getStatusCode());
        $body = $response->getData(assoc: true);
        $this->assertSame('method_not_allowed', $body['error']['type']);
    }

    #[Test]
    public function render_maps_generic_http_exception_using_its_status_code(): void
    {
        $exception = new HttpException(418, "I'm a teapot");
        $request = $this->jsonRequest();

        $response = InternalApiExceptionMapper::render($exception, $request);

        $this->assertNotNull($response);
        $this->assertSame(418, $response->getStatusCode());
        $body = $response->getData(assoc: true);
        $this->assertSame("I'm a teapot", $body['error']['message']);
    }

    #[Test]
    public function render_maps_cannot_create_data_to_422_with_fixed_message(): void
    {
        $exception = new CannotCreateData('Could not create data object');
        $request = $this->jsonRequest();

        $response = InternalApiExceptionMapper::render($exception, $request);

        $this->assertNotNull($response);
        $this->assertSame(422, $response->getStatusCode());
        $body = $response->getData(assoc: true);
        $this->assertSame('validation_error', $body['error']['type']);
        $this->assertSame('The request data could not be processed.', $body['error']['message']);
    }

    #[Test]
    public function render_maps_cannot_cast_date_to_422_without_echoing_the_input(): void
    {
        $exception = CannotCastDate::create(['Y-m-d'], DateTimeImmutable::class, 'not-a-date');

        $response = InternalApiExceptionMapper::render($exception, $this->jsonRequest());

        $this->assertNotNull($response);
        $this->assertSame(422, $response->getStatusCode());
        $body = $response->getData(assoc: true);
        $this->assertSame('validation_error', $body['error']['type']);
        $this->assertSame('The request data could not be processed.', $body['error']['message']);
    }

    #[Test]
    public function render_maps_unknown_exception_to_500_with_generic_fallback_message(): void
    {
        $exception = new RuntimeException('Internal secret details');
        $request = $this->jsonRequest();

        $response = InternalApiExceptionMapper::render($exception, $request);

        $this->assertNotNull($response);
        $this->assertSame(500, $response->getStatusCode());
        $body = $response->getData(assoc: true);
        $this->assertSame('server_error', $body['error']['type']);
        $this->assertSame('An unexpected error occurred.', $body['error']['message']);
    }

    #[Test]
    public function render_maps_permanent_api_failure_subtype_to_502(): void
    {
        $exception = new class ('test-service', 'Something permanently broken') extends PermanentApiFailure {};
        $request = $this->jsonRequest();

        $response = InternalApiExceptionMapper::render($exception, $request);

        $this->assertNotNull($response);
        $this->assertSame(502, $response->getStatusCode());
        $body = $response->getData(assoc: true);
        $this->assertSame('upstream_error', $body['error']['type']);
        $this->assertSame('An upstream service encountered an error.', $body['error']['message']);
    }

    #[Test]
    public function render_maps_product_settings_not_applicable_to_422_validation_error(): void
    {
        $exception = new ProductSettingsNotApplicableException(
            definitionExternalId: 77,
            itemType: CustomFieldItemType::Category,
        );
        $request = $this->jsonRequest();

        $response = InternalApiExceptionMapper::render($exception, $request);

        $this->assertNotNull($response);
        $this->assertSame(422, $response->getStatusCode());
        $body = $response->getData(assoc: true);
        $this->assertSame('validation_error', $body['error']['type']);
        $this->assertSame(
            'Product settings are not applicable to this custom field definition',
            $body['error']['message'],
        );
    }

    #[Test]
    public function render_exposes_product_settings_not_applicable_context_in_errors(): void
    {
        $exception = new ProductSettingsNotApplicableException(
            definitionExternalId: 77,
            itemType: CustomFieldItemType::Category,
        );
        $request = $this->jsonRequest();

        $response = InternalApiExceptionMapper::render($exception, $request);

        $this->assertNotNull($response);
        $body = $response->getData(assoc: true);
        $this->assertSame(
            [
                'code' => 'product_settings_not_applicable',
                'definition_id' => 77,
                'item_type' => 'category',
            ],
            $body['error']['errors'],
        );
    }

    private function jsonRequest(): Request
    {
        return Request::create('/api/test', 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
    }
}
