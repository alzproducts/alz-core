<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Linnworks;

use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\Linnworks\Clients\DashboardsClient;
use App\Infrastructure\Linnworks\Contracts\LinnworksTransportInterface;
use App\Infrastructure\Linnworks\Queries\CompositeDefinitionsQuery;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(DashboardsClient::class)]
final class DashboardsClientTest extends TestCase
{
    private const array CUSTOMER_ROWS = [['Customer' => 'Jane Example']];

    #[Test]
    public function a_parse_failure_logs_the_response_type_and_not_the_response(): void
    {
        $log = Log::spy();

        $this->assertQueryFails(['Results' => self::CUSTOMER_ROWS]);

        $log->shouldHaveReceived('critical')
            ->withArgs(static fn(string $message, array $context): bool => \array_keys($context) === ['error', 'response_type']
                && $context['response_type'] === 'array'
                && ! \str_contains($context['error'], 'Jane Example'))
            ->once();
    }

    #[Test]
    public function a_query_error_logs_the_vendor_message_and_not_the_response(): void
    {
        $log = Log::spy();

        $this->assertQueryFails([
            'IsError' => true,
            'ErrorMessage' => 'Invalid column name',
            'TotalResults' => 1,
            'Columns' => [],
            'Results' => self::CUSTOMER_ROWS,
        ]);

        $log->shouldHaveReceived('error')
            ->withArgs(static fn(string $message, array $context): bool => \array_keys($context) === ['sql', 'response_message']
                && $context['response_message'] === 'Invalid column name')
            ->once();
    }

    /**
     * @param array<string, mixed> $body
     */
    private function assertQueryFails(array $body): void
    {
        $transport = Mockery::mock(LinnworksTransportInterface::class);
        $transport->allows('post')->andReturn(new Response(new Psr7Response(200, [], \json_encode($body, \JSON_THROW_ON_ERROR))));

        try {
            (new DashboardsClient($transport))->execute(new CompositeDefinitionsQuery());
            $this->fail('Expected InvalidApiResponseException to be thrown');
        } catch (InvalidApiResponseException) {
        }
    }
}
