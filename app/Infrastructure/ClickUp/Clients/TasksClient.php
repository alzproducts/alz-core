<?php

declare(strict_types=1);

namespace App\Infrastructure\ClickUp\Clients;

use App\Application\ClickUp\DTOs\ClickUpTaskDataDTO;
use App\Application\ClickUp\Queries\ClickUpTaskQueryParams;
use App\Application\Contracts\ClickUp\TasksClientInterface;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Infrastructure\ClickUp\ClickUpErrorHandler;
use App\Infrastructure\ClickUp\ClickUpHttpTransport;
use App\Infrastructure\ClickUp\Responses\TaskResponse;
use Exception;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;

final readonly class TasksClient implements TasksClientInterface
{
    public const int MAX_PAGES_PER_LIST = 10;

    public function __construct(
        private ClickUpHttpTransport $transport,
    ) {}

    /**
     * @return list<ClickUpTaskDataDTO>
     *
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getTasksForList(ApiKeyToken $token, string $listId, ClickUpTaskQueryParams $params): array
    {
        $query = self::buildQuery($params);
        $tasksById = [];

        for ($page = 0; $page < self::MAX_PAGES_PER_LIST; $page++) {
            $response = $this->transport->get($token, "/list/{$listId}/task", [...$query, 'page' => $page]);
            $tasks = self::parseTasks($response);

            foreach ($tasks as $task) {
                $tasksById[$task->id] ??= $task;
            }

            if ($tasks === [] || $response->json('last_page') === true) {
                return \array_values($tasksById);
            }
        }

        Log::warning('ClickUp task list cut at the page cap', [
            'list_id' => $listId,
            'max_pages' => self::MAX_PAGES_PER_LIST,
        ]);

        return \array_values($tasksById);
    }

    /**
     * @throws ResourceNotFoundException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ExternalServiceUnavailableException
     */
    public function updateStatus(ApiKeyToken $token, string $taskId, string $status): void
    {
        $this->transport->put($token, "/task/{$taskId}", ['status' => $status]);
    }

    /**
     * @return list<ClickUpTaskDataDTO>
     *
     * @throws InvalidApiResponseException
     */
    private static function parseTasks(Response $response): array
    {
        $rawTasks = $response->json('tasks');

        if (!\is_array($rawTasks)) {
            throw new InvalidApiResponseException('ClickUp', 'Task list page holds no tasks array');
        }

        try {
            $tasks = [];
            foreach ($rawTasks as $task) {
                if (\is_array($task)) {
                    $tasks[] = TaskResponse::from($task)->toDto();
                }
            }

            return $tasks;
        } catch (Exception $e) {
            throw ClickUpErrorHandler::handleUnparseableResponse($e);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function buildQuery(ClickUpTaskQueryParams $params): array
    {
        $query = [];

        if ($params->statuses !== []) {
            $query['statuses'] = $params->statuses;
        }

        if ($params->tags !== []) {
            $query['tags'] = $params->tags;
        }

        return $query;
    }
}
