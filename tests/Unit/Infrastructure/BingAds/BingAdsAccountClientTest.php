<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\BingAds;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Infrastructure\BingAds\BingAdsAccountClient;
use App\Infrastructure\BingAds\BingAdsConfig;
use App\Infrastructure\BingAds\BingAdsRestTransport;
use App\Infrastructure\BingAds\BingAdsSession;
use App\Infrastructure\BingAds\BingAdsSessionManager;
use App\Infrastructure\Support\TransientLogThrottle;
use DateTimeImmutable;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Microsoft's answers go through the real SDK, so its habit of returning a fault instead of throwing it is covered.
 */
#[CoversClass(BingAdsAccountClient::class)]
#[CoversClass(BingAdsRestTransport::class)]
#[Group('bypass-finals')]
final class BingAdsAccountClientTest extends TestCase
{
    private BingAdsSessionManager&MockInterface $sessions;

    private MockHandler $microsoft;

    private BingAdsAccountClient $client;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->sessions = Mockery::mock(BingAdsSessionManager::class);
        $this->sessions->shouldReceive('getSession')->andReturn(new BingAdsSession('token', new DateTimeImmutable('+1 hour')));
        $this->microsoft = new MockHandler();

        $config = new BingAdsConfig(
            clientId: 'client',
            clientSecret: 'secret',
            refreshToken: 'refresh',
            developerToken: 'developer',
            accountId: '123',
            customerId: '456',
            environment: 'Production',
            reportPollIntervalSeconds: 1,
            reportPollMaxAttempts: 1,
        );

        $this->client = new BingAdsAccountClient(
            new BingAdsRestTransport($this->sessions, $config, $this->app->make(TransientLogThrottle::class)),
            '123',
            new Client(['handler' => HandlerStack::create($this->microsoft)]),
        );
    }

    #[Test]
    public function the_configured_account_is_accepted_when_it_is_in_pounds(): void
    {
        $this->microsoft->append(new Response(200, [], '{"Account":{"Id":"123","CurrencyCode":"GBP"}}'));

        $this->client->requirePounds();

        $request = $this->microsoft->getLastRequest();
        $this->assertNotNull($request);
        $this->assertJsonStringEqualsJsonString('{"AccountId":"123"}', (string) $request->getBody());
    }

    #[Test]
    public function an_account_not_in_pounds_is_refused(): void
    {
        $this->microsoft->append(new Response(200, [], '{"Account":{"Id":"123","CurrencyCode":"EUR"}}'));

        try {
            $this->client->requirePounds();
            self::fail('Expected UnexpectedApiResultException');
        } catch (UnexpectedApiResultException $e) {
            $this->assertStringContainsString('got EUR', $e->reason);
        }
    }

    #[Test]
    public function an_account_read_refused_with_401_is_an_authentication_failure(): void
    {
        $this->microsoft->append(new Response(401, [], '{"TrackingId":"t-1","Type":"AdApiFaultDetail","Errors":[{"Code":109}]}'));
        $this->sessions->shouldReceive('invalidate')->once();

        $this->expectException(AuthenticationExpiredException::class);

        $this->client->requirePounds();
    }
}
