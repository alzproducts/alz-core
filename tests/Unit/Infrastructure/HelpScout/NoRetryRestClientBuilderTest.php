<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\HelpScout;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\HelpScout\Clients\ConversationWriteClient;
use App\Infrastructure\HelpScout\HelpScoutConfig;
use App\Infrastructure\HelpScout\Mappers\CustomerMapper;
use App\Infrastructure\HelpScout\Services\NameFormatterService;
use App\Infrastructure\HelpScout\Services\PhoneFormatterService;
use App\Infrastructure\HelpScout\Support\NoRetryRestClientBuilder;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request;
use HelpScout\Api\ApiClient;
use Illuminate\Support\Facades\Log;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(NoRetryRestClientBuilder::class)]
#[Group('unit')]
final class NoRetryRestClientBuilderTest extends TestCase
{
    private const int TIMEOUT_SECONDS = 7;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Log::spy();
    }

    #[Test]
    public function a_write_that_fails_to_connect_is_sent_once_with_the_configured_timeout(): void
    {
        $failure = new ConnectException('Connection timed out', new Request('POST', 'conversations/42/notes'));
        $mockHandler = new MockHandler(\array_fill(0, 5, $failure));
        $writeClient = self::writeClientOver($mockHandler);

        $thrown = null;
        try {
            $writeClient->addNoteToConversation(IntId::from(42), 'note', IntId::from(7));
        } catch (ExternalServiceUnavailableException $e) {
            $thrown = $e;
        }

        $this->assertInstanceOf(ExternalServiceUnavailableException::class, $thrown);
        $this->assertInstanceOf(ConnectException::class, $thrown->getPrevious());
        $this->assertSame(4, $mockHandler->count(), 'Exactly one of the five queued failures should be consumed');
        $this->assertSame(self::TIMEOUT_SECONDS, $mockHandler->getLastOptions()['timeout'] ?? null);
        $this->assertSame('POST', $mockHandler->getLastRequest()?->getMethod());
    }

    private static function writeClientOver(MockHandler $transport): ConversationWriteClient
    {
        $builder = new NoRetryRestClientBuilder(
            [
                'auth' => ['type' => 'client_credentials', 'appId' => 'app-id', 'appSecret' => 'app-secret'],
                'guzzle' => ['timeout' => self::TIMEOUT_SECONDS],
            ],
            $transport(...),
        );
        $apiClient = new ApiClient($builder->build());
        $apiClient->setAccessToken('test-access-token');

        return new ConversationWriteClient(
            $apiClient,
            new HelpScoutConfig(mailboxes: ['support' => 123], timeoutSeconds: self::TIMEOUT_SECONDS),
            new CustomerMapper(new NameFormatterService(), new PhoneFormatterService()),
        );
    }
}
