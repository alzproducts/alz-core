<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\HelpScout;

use App\Application\HelpScout\Queries\ConversationQueryParams;
use App\Domain\ContactSubmission\ValueObjects\FormReference;
use App\Domain\CustomerService\ValueObjects\Conversation;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\HelpScout\Clients\ConversationsClient;
use App\Infrastructure\HelpScout\HelpScoutConfig;
use App\Infrastructure\HelpScout\HelpScoutErrorHandler;
use App\Infrastructure\HelpScout\HelpScoutHttpTransport;
use App\Infrastructure\Support\TransientLogThrottle;
use GuzzleHttp\Promise\Promise;
use GuzzleHttp\Promise\PromiseInterface;
use HelpScout\Api\ApiClient;
use HelpScout\Api\Http\Authenticator;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\RequestInterface;
use Tests\TestCase;

#[CoversClass(ConversationsClient::class)]
final class ConversationsClientPagingTest extends TestCase
{
    private const int PAGE_SIZE = 25;

    private const int AGENT_ID = 7;

    private const int OTHER_AGENT_ID = 8;

    private ConversationsClient $client;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $authenticator = Mockery::mock(Authenticator::class);
        $authenticator->allows('getAuthHeader')->andReturn(['Authorization' => 'Bearer test-token']);

        $sdkClient = Mockery::mock(ApiClient::class);
        $sdkClient->allows('getAuthenticator')->andReturn($authenticator);

        /** @var HttpFactory $factory */
        $factory = Http::getFacadeRoot();

        $this->client = new ConversationsClient(new HelpScoutHttpTransport(
            new HelpScoutConfig(mailboxes: ['support' => 1], timeoutSeconds: 30, retryAttempts: 3),
            $sdkClient,
            $factory,
            new HelpScoutErrorHandler(\app(TransientLogThrottle::class)),
        ));
    }

    #[Test]
    public function get_conversations_reads_every_page(): void
    {
        $this->fakeLists([self::AGENT_ID => \range(1, 30)]);

        $conversations = $this->client->getConversations(ConversationQueryParams::assigned(self::AGENT_ID));

        self::assertSame(\range(1, 30), self::ids($conversations));
    }

    #[Test]
    public function batch_reads_every_page_of_each_query(): void
    {
        $this->fakeLists([
            self::AGENT_ID => \range(1, 30),
            self::OTHER_AGENT_ID => [101, 102, 103],
        ]);

        $lists = $this->client->getConversationsBatch([
            ConversationQueryParams::assigned(self::AGENT_ID),
            ConversationQueryParams::assigned(self::OTHER_AGENT_ID),
        ]);

        self::assertSame([\range(1, 30), [101, 102, 103]], \array_map(self::ids(...), $lists));
    }

    #[Test]
    public function conversation_repeated_across_pages_is_returned_once(): void
    {
        $this->fakeLists([self::AGENT_ID => [...\range(1, 25), 25, 26]]);

        $conversations = $this->client->getConversations(ConversationQueryParams::assigned(self::AGENT_ID));

        self::assertSame(\range(1, 26), self::ids($conversations));
    }

    #[Test]
    public function pages_that_finish_out_of_order_keep_their_page_order(): void
    {
        $this->serveListsWithOneSlowRequest([self::AGENT_ID => \range(1, 250)], self::AGENT_ID, slowPage: 2);

        $conversations = $this->client->getConversations(ConversationQueryParams::assigned(self::AGENT_ID));

        self::assertSame(\range(1, 250), self::ids($conversations));
    }

    #[Test]
    public function first_pages_that_finish_out_of_order_stay_with_their_query(): void
    {
        $this->serveListsWithOneSlowRequest(
            [self::AGENT_ID => \range(1, 30), self::OTHER_AGENT_ID => [101, 102, 103]],
            self::AGENT_ID,
            slowPage: 1,
        );

        $lists = $this->client->getConversationsBatch([
            ConversationQueryParams::assigned(self::AGENT_ID),
            ConversationQueryParams::assigned(self::OTHER_AGENT_ID),
        ]);

        self::assertSame([\range(1, 30), [101, 102, 103]], \array_map(self::ids(...), $lists));
    }

    #[Test]
    public function later_page_is_retried_after_a_server_error(): void
    {
        $failed = false;

        Http::fake(static function (Request $request) use (&$failed): PromiseInterface {
            $query = (string) \parse_url($request->url(), \PHP_URL_QUERY);

            if (!$failed && \str_ends_with($query, 'page=2')) {
                $failed = true;

                return Http::response(status: 503);
            }

            return self::listResponse($query, [self::AGENT_ID => \range(1, 30)]);
        });

        $conversations = $this->client->getConversations(ConversationQueryParams::assigned(self::AGENT_ID));

        self::assertTrue($failed);
        self::assertSame(\range(1, 30), self::ids($conversations));
    }

    #[Test]
    public function single_page_list_sends_one_request(): void
    {
        $this->fakeLists([self::AGENT_ID => \range(1, 25)]);

        $conversations = $this->client->getConversations(ConversationQueryParams::assigned(self::AGENT_ID));

        self::assertCount(25, $conversations);
        Http::assertSentCount(1);
    }

    #[Test]
    public function list_stops_at_the_page_cap(): void
    {
        $this->fakeLists([self::AGENT_ID => \range(1, 260)]);

        $conversations = $this->client->getConversations(ConversationQueryParams::assigned(self::AGENT_ID));

        self::assertSame(\range(1, 250), self::ids($conversations));
        Http::assertSentCount(10);
    }

    #[Test]
    public function list_past_the_page_cap_logs_a_warning(): void
    {
        Log::spy();
        $this->fakeLists([
            self::AGENT_ID => \range(1, 260),
            self::OTHER_AGENT_ID => \range(1, 250),
        ]);

        $this->client->getConversationsBatch([
            ConversationQueryParams::todos(self::AGENT_ID),
            ConversationQueryParams::assigned(self::OTHER_AGENT_ID),
        ]);

        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(static fn(string $message, array $context): bool => $context['query'] === 'todos' && $context['total'] === 260);
    }

    #[Test]
    public function find_matches_sends_one_request(): void
    {
        $this->fakeLists(['' => \range(1, 30)]);

        $conversations = $this->client->findMatches(
            ConversationQueryParams::contactFormRetry(FormReference::fromSubmissionId('0b7e4c1a-5d2f'), 321),
        );

        self::assertCount(25, $conversations);
        Http::assertSentCount(1);
    }

    #[Test]
    public function list_without_page_data_is_refused(): void
    {
        Http::fake(['*' => Http::response(['_embedded' => ['conversations' => []]])]);

        $this->expectException(InvalidApiResponseException::class);

        $this->client->getConversations(ConversationQueryParams::assigned(self::AGENT_ID));
    }

    /**
     * @param array<int|string, list<int>> $idsByAgent
     */
    private function fakeLists(array $idsByAgent): void
    {
        Http::fake(static fn(Request $request): PromiseInterface => self::listResponse(
            (string) \parse_url($request->url(), \PHP_URL_QUERY),
            $idsByAgent,
        ));
    }

    /**
     * Http::fake waits for each response as it is sent, so it can never finish requests out of order.
     *
     * @param array<int, list<int>> $idsByAgent
     */
    private function serveListsWithOneSlowRequest(array $idsByAgent, int $slowAgentId, int $slowPage): void
    {
        Http::globalOptions(['handler' => static function (RequestInterface $request) use ($idsByAgent, $slowAgentId, $slowPage): PromiseInterface {
            $response = self::listResponse($request->getUri()->getQuery(), $idsByAgent);
            \parse_str($request->getUri()->getQuery(), $query);

            if ((int) $query['assigned_to'] !== $slowAgentId || (int) ($query['page'] ?? 1) !== $slowPage) {
                return $response;
            }

            $slow = new Promise(static function () use (&$slow, $response): void {
                $slow?->resolve($response);
            });

            return $slow;
        }]);
    }

    /**
     * @param array<int|string, list<int>> $idsByAgent
     */
    private static function listResponse(string $queryString, array $idsByAgent): PromiseInterface
    {
        \parse_str($queryString, $query);
        $ids = $idsByAgent[$query['assigned_to'] ?? ''];
        $number = (int) ($query['page'] ?? 1);

        return Http::response([
            '_embedded' => ['conversations' => \array_map(
                self::conversationPayload(...),
                \array_slice($ids, ($number - 1) * self::PAGE_SIZE, self::PAGE_SIZE),
            )],
            'page' => [
                'size' => self::PAGE_SIZE,
                'totalElements' => \count($ids),
                'totalPages' => (int) \ceil(\count($ids) / self::PAGE_SIZE),
                'number' => $number,
            ],
        ]);
    }

    /**
     * @param list<Conversation> $conversations
     *
     * @return list<int>
     */
    private static function ids(array $conversations): array
    {
        return \array_map(static fn(Conversation $conversation): int => $conversation->id, $conversations);
    }

    /**
     * @return array<string, mixed>
     */
    private static function conversationPayload(int $id): array
    {
        return [
            'id' => $id,
            'number' => $id,
            'subject' => 'Order query',
            'status' => 'active',
            'type' => 'email',
            'mailboxId' => 321,
            'folderId' => null,
            'createdAt' => '2024-01-15T10:00:05Z',
            'updatedAt' => null,
            'userUpdatedAt' => null,
            'closedAt' => null,
            'primaryCustomer' => null,
            'assignee' => null,
            'customerWaitingSince' => null,
            'snooze' => null,
            'tags' => [],
            'preview' => null,
            'threads' => null,
        ];
    }
}
