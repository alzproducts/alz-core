<?php

declare(strict_types=1);

namespace App\Presentation\Http\Shopwired\Passthrough;

use App\Application\Shopwired\DTOs\ShopwiredPassthroughRequestDTO;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class ShopwiredPassthroughRequestFactory
{
    private const string ROUTE_PREFIX = '/api/shopwired/';

    /** Parent folders, Windows separators, and the start of an absolute URL. */
    private const array REFUSED_IN_PATH = ['..', '\\', ':/'];

    /**
     * Reads the request as sent: Laravel's input helpers trim strings, and getQueryString() reorders and re-encodes.
     *
     * @throws BadRequestHttpException
     */
    public static function fromRequest(Request $request): ShopwiredPassthroughRequestDTO
    {
        $query = $request->server->get('QUERY_STRING');
        $path = self::path($request);

        if (self::createsRefund($request->getRealMethod(), $path)) {
            throw new BadRequestHttpException('Refunds are sent by alz-core, not through this path.');
        }

        return new ShopwiredPassthroughRequestDTO(
            method: $request->getRealMethod(),
            path: $path,
            query: \is_string($query) ? $query : '',
            body: $request->getContent(),
            contentType: $request->headers->get('Content-Type'),
        );
    }

    /**
     * Only the refunds feature may send a refund, as it records each one before sending and never repeats it.
     */
    private static function createsRefund(string $method, string $path): bool
    {
        $decoded = \mb_strtolower(\rawurldecode(\rawurldecode($path)));
        $resource = \mb_strstr($decoded . '?', '?', true);
        $segments = \array_values(\array_filter(
            \array_map(\mb_trim(...), \explode('/', (string) $resource)),
            static fn(string $segment): bool => $segment !== '' && $segment !== '.',
        ));

        return $method !== Request::METHOD_GET
            && \count($segments) === 3
            && $segments[0] === 'orders'
            && $segments[2] === 'refunds';
    }

    /**
     * @throws BadRequestHttpException
     */
    private static function path(Request $request): string
    {
        $encodedPath = $request->getPathInfo();
        $path = \mb_substr($encodedPath, \mb_strlen(self::ROUTE_PREFIX));

        if (!\str_starts_with($encodedPath, self::ROUTE_PREFIX) || self::isRefused($path)) {
            throw new BadRequestHttpException('This ShopWired path is not allowed.');
        }

        return $path;
    }

    private static function isRefused(string $path): bool
    {
        $decoded = \rawurldecode(\rawurldecode($path));

        return \str_starts_with($decoded, '/')
            || \array_any(self::REFUSED_IN_PATH, static fn(string $refused): bool => \str_contains($decoded, $refused));
    }
}
