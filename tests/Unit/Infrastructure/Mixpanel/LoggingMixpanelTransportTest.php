<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Mixpanel;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Infrastructure\Mixpanel\Contracts\MixpanelTransportInterface;
use App\Infrastructure\Mixpanel\Enums\MixpanelLogLevel;
use App\Infrastructure\Mixpanel\LoggingMixpanelTransport;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class LoggingMixpanelTransportTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    #[Test]
    public function it_delegates_to_inner_transport_and_logs(): void
    {
        $innerTransport = Mockery::mock(MixpanelTransportInterface::class);
        $expectedResponse = $this->createMockResponse(200);

        $innerTransport
            ->shouldReceive('request')
            ->once()
            ->with('POST', 'https://api.mixpanel.com/import?project_id=123', '{"event":"test"}', 'application/json', true)
            ->andReturn($expectedResponse);

        Log::shouldReceive('debug')->twice();

        $transport = new LoggingMixpanelTransport($innerTransport, MixpanelLogLevel::Info);

        $response = $transport->request('POST', 'https://api.mixpanel.com/import?project_id=123', '{"event":"test"}', 'application/json', true);

        $this->assertSame($expectedResponse, $response);
    }

    #[Test]
    public function it_propagates_exceptions_from_inner_transport(): void
    {
        $innerTransport = Mockery::mock(MixpanelTransportInterface::class);

        $innerTransport
            ->shouldReceive('request')
            ->once()
            ->andThrow(new ExternalServiceUnavailableException('Mixpanel'));

        Log::shouldReceive('debug')->once();

        $transport = new LoggingMixpanelTransport($innerTransport, MixpanelLogLevel::Info);

        $this->expectException(ExternalServiceUnavailableException::class);

        $transport->request('POST', 'https://api.mixpanel.com/import', '{}', 'application/json');
    }

    private function createMockResponse(int $statusCode): Response&MockInterface
    {
        $response = Mockery::mock(Response::class);
        $response->shouldReceive('status')->andReturn($statusCode);
        $response->shouldReceive('body')->andReturn('{}');

        return $response;
    }
}
