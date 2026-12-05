<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\HelpScout;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\HelpScout\HelpScoutClientFactory;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Log;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
#[Group('unit')]
final class HelpScoutClientFactoryTest extends TestCase
{
    private const int TIMEOUT_SECONDS = 7;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Log::spy();
        \config([
            'helpscout.timeout_seconds' => self::TIMEOUT_SECONDS,
            'helpscout.mailboxes' => ['support' => 123],
            'helpscout.auth' => ['type' => 'client_credentials', 'appId' => 'app-id', 'appSecret' => 'app-secret'],
        ]);
    }

    #[Override]
    protected function tearDown(): void
    {
        HelpScoutClientFactory::reset();

        parent::tearDown();
    }

    #[Test]
    public function the_write_client_sends_with_the_configured_timeout(): void
    {
        $failure = new ConnectException('Connection timed out', new Request('POST', 'conversations/42/notes'));
        $token = new Response(200, ['Content-Type' => 'application/json'], '{"access_token":"test-token","expires_in":7200}');
        $transport = new MockHandler([$token, $failure]);
        HelpScoutClientFactory::useSdkTransport($transport(...));

        $thrown = null;
        try {
            HelpScoutClientFactory::createConversationWriteClient()
                ->addNoteToConversation(IntId::from(42), 'note', IntId::from(7));
        } catch (ExternalServiceUnavailableException $e) {
            $thrown = $e;
        }

        self::assertInstanceOf(ExternalServiceUnavailableException::class, $thrown);
        self::assertSame('POST', $transport->getLastRequest()?->getMethod());
        self::assertStringEndsWith('conversations/42/notes', (string) $transport->getLastRequest()?->getUri());
        self::assertSame(self::TIMEOUT_SECONDS, $transport->getLastOptions()['timeout'] ?? null);
    }
}
