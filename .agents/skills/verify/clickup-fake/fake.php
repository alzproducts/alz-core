<?php

declare(strict_types=1);

namespace Verify\ClickUpFake;

/**
 * The verify stack's ClickUp vendor fake (ADR-0020), the router script of `php -S` in the clickup-fake service.
 *
 * Stateless, with no database: it serves one fixed user and a fixed task set, and acknowledges task updates without
 * keeping them. Each request except /health appends one JSON line (method, path, query, body, status; never headers)
 * to $FAKE_LOG.
 */

/**
 * @return list<array{id: string, name: string, due: string|null, tag: string}>
 */
function tasks(): array
{
    return [
        ['id' => 'verifytask1', 'name' => 'Check the verify product photos', 'due' => '1767225600000', 'tag' => 'photos'],
        ['id' => 'verifytask2', 'name' => 'Update the verify product copy', 'due' => null, 'tag' => 'copy'],
    ];
}

function setting(string $name, string $default): string
{
    $value = \getenv($name);

    return \is_string($value) && $value !== '' ? $value : $default;
}

/**
 * @param array{id: string, name: string, due: string|null, tag: string} $task
 *
 * @return array<string, mixed>
 */
function task(array $task): array
{
    return [
        'id' => $task['id'],
        'name' => $task['name'],
        'status' => ['status' => 'to do', 'color' => '#d3d3d3'],
        'due_date' => $task['due'],
        'url' => 'https://app.clickup.com/t/' . $task['id'],
        'tags' => [['name' => $task['tag']]],
    ];
}

/**
 * @return array{int, mixed}|null
 */
function taskUpdate(string $taskId): ?array
{
    foreach (tasks() as $known) {
        if ($known['id'] === $taskId) {
            return [200, task($known)];
        }
    }

    return null;
}

/**
 * @return array{int, mixed}
 */
function route(string $method, string $path): array
{
    $route = (string) \preg_replace('#^/api/v2#', '', $path);
    $answer = null;

    if ($method === 'GET' && $route === '/user') {
        $answer = [200, ['user' => ['id' => 9000001, 'username' => 'Verify User', 'email' => 'verify-user@example.test']]];
    } elseif ($method === 'GET' && \preg_match('#^/list/[^/]+/task$#', $route) === 1) {
        $answer = [200, ['tasks' => \array_map(task(...), tasks()), 'last_page' => true]];
    } elseif ($method === 'PUT' && \preg_match('#^/task/([^/]+)$#', $route, $match) === 1) {
        $answer = taskUpdate($match[1]);
    }

    // intentional: 404, not 5xx, so the app's transport fails fast instead of retrying an unfaked route.
    return $answer ?? [404, ['err' => 'The verify ClickUp fake does not serve this route', 'ECODE' => 'VERIFY_404']];
}

$requestMethod = \is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : 'GET';
$requestUri = \is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
$requestPath = (string) \parse_url($requestUri, PHP_URL_PATH);

if ($requestPath === '/health') {
    echo 'ok';

    return true;
}

$queryString = \is_string($_SERVER['QUERY_STRING'] ?? null) ? $_SERVER['QUERY_STRING'] : '';
$requestBody = (string) \file_get_contents('php://input');

[$status, $payload] = route($requestMethod, $requestPath);

\http_response_code($status);
\header('Content-Type: application/json');
echo \json_encode($payload, JSON_UNESCAPED_SLASHES);

\file_put_contents(
    setting('FAKE_LOG', '/logs/requests.log'),
    \json_encode(['method' => $requestMethod, 'path' => $requestPath, 'query' => $queryString, 'body' => $requestBody, 'status' => $status], JSON_UNESCAPED_SLASHES) . PHP_EOL,
    FILE_APPEND | LOCK_EX,
);

return true;
