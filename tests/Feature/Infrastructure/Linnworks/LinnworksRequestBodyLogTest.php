<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Linnworks;

use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Infrastructure\Linnworks\Contracts\LinnworksTransportInterface;
use App\Infrastructure\Linnworks\Enums\LinnworksLogLevel;
use App\Infrastructure\Linnworks\LinnworksConfig;
use App\Infrastructure\Linnworks\LinnworksErrorHandler;
use App\Infrastructure\Linnworks\LinnworksHttpTransport;
use App\Infrastructure\Linnworks\LinnworksSession;
use App\Infrastructure\Linnworks\LinnworksSessionManager;
use App\Infrastructure\Linnworks\LoggingLinnworksTransport;
use App\Infrastructure\Support\TransientLogThrottle;
use DateTimeImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(LinnworksErrorHandler::class)]
#[CoversClass(LinnworksHttpTransport::class)]
#[CoversClass(LoggingLinnworksTransport::class)]
#[Group('bypass-finals')]
final class LinnworksRequestBodyLogTest extends TestCase
{
    private const array PARAMS = [
        'orderId' => 9,
        'info' => ['Address' => ['EmailAddress' => 'jo@example.test'], 'PostCode' => 'LS1 1AA', 'Country' => 'GB'],
    ];

    private const string REDACTED_INFO = '{"Address":"[REDACTED]","PostCode":"[REDACTED]","Country":"GB"}';

    #[Test]
    public function linnworks_refusal_logs_the_redacted_request(): void
    {
        $log = Log::spy();
        Http::fake(['*' => Http::response(['Message' => 'orderId is not valid'], 400)]);

        try {
            self::transport()->postFormParams('/api/Orders/SetOrderCustomerInfo', self::PARAMS);
            self::fail('The refusal was not reported.');
        } catch (InvalidApiRequestException) {
            $log->shouldHaveReceived('error')->once()->withArgs(
                static fn(string $message, array $context): bool => $message === 'Linnworks API invalid request'
                    && \json_decode($context['request_body'], true) === ['orderId' => 9, 'info' => self::REDACTED_INFO],
            );
        }
    }

    #[Test]
    public function a_successful_request_logs_no_body(): void
    {
        $log = Log::spy();
        Http::fake(['*' => Http::response([], 200)]);

        self::transport()->postFormParams('/api/Orders/SetOrderCustomerInfo', self::PARAMS);

        $log->shouldNotHaveReceived('error');
        $log->shouldNotHaveReceived('warning');
    }

    #[Test]
    public function the_debug_logger_redacts_both_bodies(): void
    {
        $log = Log::spy();
        $body = ['town' => 'Leeds', 'sku' => 'A'];
        Http::fake(['*' => Http::response($body, 200)]);

        new LoggingLinnworksTransport(self::transport(), LinnworksLogLevel::Debug)->postJson('/api/Any', $body);

        foreach (['Linnworks API request', 'Linnworks API response'] as $expected) {
            $log->shouldHaveReceived('debug')->withArgs(
                static fn(string $message, array $context): bool => $message === $expected
                    && $context['body'] === '{"town":"[REDACTED]","sku":"A"}',
            )->once();
        }
    }

    private static function transport(): LinnworksTransportInterface
    {
        $sessions = Mockery::mock(LinnworksSessionManager::class);
        $sessions->allows('getSession')->andReturn(new LinnworksSession(
            token: 'session-token',
            serverUrl: 'https://eu-ext.linnworks.net',
            expiresAt: new DateTimeImmutable('+1 hour'),
        ));

        return new LinnworksHttpTransport(
            new LinnworksConfig(applicationId: 'id', applicationSecret: 'secret', installationToken: 'install'),
            $sessions,
            new LinnworksErrorHandler(\app(TransientLogThrottle::class)),
        );
    }
}
