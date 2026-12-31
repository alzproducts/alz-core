<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\ClickUp;

use App\Application\ClickUp\DTOs\ClickUpTaskDataDTO;
use App\Application\ClickUp\Queries\ClickUpTaskQueryParams;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\ClickUp\ClickUpConfig;
use App\Infrastructure\ClickUp\ClickUpHttpTransport;
use App\Infrastructure\ClickUp\Clients\TasksClient;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(TasksClient::class)]
#[CoversClass(ClickUpHttpTransport::class)]
final class TasksClientPagingTest extends TestCase
{
    private const int PAGE_SIZE = 100;

    private const string LIST_ID = '901';

    private TasksClient $client;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        /** @var HttpFactory $factory */
        $factory = Http::getFacadeRoot();

        $this->client = new TasksClient(new ClickUpHttpTransport(
            new ClickUpConfig(baseUrl: 'https://clickup.test/api/v2', timeoutSeconds: 15),
            $factory,
        ));
    }

    #[Test]
    public function get_tasks_reads_every_page(): void
    {
        $this->fakeList(\range(1, 130));

        self::assertSame(self::taskIds(\range(1, 130)), $this->fetchIds());
    }

    #[Test]
    public function single_page_list_sends_one_request(): void
    {
        $this->fakeList(\range(1, 100));

        self::assertCount(100, $this->fetchIds());
        Http::assertSentCount(1);
    }

    #[Test]
    public function list_that_never_reports_its_last_page_ends_at_an_empty_page(): void
    {
        $this->fakeList(\range(1, 130), reportsLastPage: false);

        self::assertSame(self::taskIds(\range(1, 130)), $this->fetchIds());
        Http::assertSentCount(3);
    }

    #[Test]
    public function task_repeated_across_pages_is_returned_once(): void
    {
        $this->fakeList([...\range(1, 100), 100, 101]);

        self::assertSame(self::taskIds(\range(1, 101)), $this->fetchIds());
    }

    #[Test]
    public function list_past_the_page_cap_stops_and_logs_a_warning(): void
    {
        Log::spy();
        $this->fakeList(\range(1, 1001));

        self::assertSame(self::taskIds(\range(1, 1000)), $this->fetchIds());
        Http::assertSentCount(10);
        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(static fn(string $message, array $context): bool => $context['list_id'] === self::LIST_ID);
    }

    #[Test]
    public function list_that_ends_on_the_page_cap_logs_no_warning(): void
    {
        Log::spy();
        $this->fakeList(\range(1, 1000));

        self::assertCount(1000, $this->fetchIds());
        Log::shouldNotHaveReceived('warning');
    }

    #[Test]
    public function later_page_without_a_task_list_is_refused(): void
    {
        Http::fakeSequence()
            ->push(['tasks' => [['id' => 'task1', 'name' => 'Task', 'due_date' => null, 'url' => null]], 'last_page' => false])
            ->push('<html>maintenance</html>');

        $this->expectException(InvalidApiResponseException::class);

        $this->fetchIds();
    }

    #[Test]
    public function filters_are_sent_as_repeated_keys(): void
    {
        $this->fakeList([1]);

        $this->fetchIds(new ClickUpTaskQueryParams(statuses: ['to do', 'in progress'], tags: ['photos']));

        self::assertSame(
            [['page=0', 'statuses[]=in progress', 'statuses[]=to do', 'tags[]=photos']],
            self::sentQueries(),
        );
    }

    #[Test]
    public function filters_are_sent_on_every_page(): void
    {
        $this->fakeList(\range(1, 130));

        $this->fetchIds(new ClickUpTaskQueryParams(statuses: ['to do'], tags: ['photos']));

        self::assertSame(
            [
                ['page=0', 'statuses[]=to do', 'tags[]=photos'],
                ['page=1', 'statuses[]=to do', 'tags[]=photos'],
            ],
            self::sentQueries(),
        );
    }

    /**
     * @return list<string>
     */
    private function fetchIds(ClickUpTaskQueryParams $params = new ClickUpTaskQueryParams()): array
    {
        return \array_map(
            static fn(ClickUpTaskDataDTO $task): string => $task->id,
            $this->client->getTasksForList(new ApiKeyToken('test-token'), self::LIST_ID, $params),
        );
    }

    /**
     * @param list<int> $numbers
     */
    private function fakeList(array $numbers, bool $reportsLastPage = true): void
    {
        Http::fake(static function (Request $request) use ($numbers, $reportsLastPage): PromiseInterface {
            \parse_str((string) \parse_url($request->url(), \PHP_URL_QUERY), $query);
            $page = (int) ($query['page'] ?? 0);
            $body = ['tasks' => \array_map(
                static fn(string $id): array => ['id' => $id, 'name' => 'Task', 'due_date' => null, 'url' => null],
                self::taskIds(\array_slice($numbers, $page * self::PAGE_SIZE, self::PAGE_SIZE)),
            )];

            return Http::response($reportsLastPage
                ? [...$body, 'last_page' => ($page + 1) * self::PAGE_SIZE >= \count($numbers)]
                : $body);
        });
    }

    /**
     * @param list<int> $numbers
     *
     * @return list<string>
     */
    private static function taskIds(array $numbers): array
    {
        return \array_map(static fn(int $number): string => "task{$number}", $numbers);
    }

    /**
     * @return list<list<string>> the decoded, sorted query pairs of each request
     */
    private static function sentQueries(): array
    {
        $queries = [];

        foreach (Http::recorded() as [$request]) {
            $pairs = \explode('&', \urldecode((string) \parse_url($request->url(), \PHP_URL_QUERY)));
            \sort($pairs);
            $queries[] = $pairs;
        }

        return $queries;
    }
}
