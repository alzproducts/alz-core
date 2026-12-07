<?php

declare(strict_types=1);

namespace App\Presentation\Http\HelpScout\Middleware;

use App\Domain\CustomerService\Exceptions\CustomerServiceAgentNotFoundException;
use App\Presentation\Http\Api\Responses\ApiErrorResponseDTO;
use App\Presentation\Http\Api\Responses\ApiErrorTypeEnum;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as IlluminateResponse;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final readonly class HandleHelpScoutExceptionsMiddleware
{
    /**
     * The routing pipeline renders a controller's exception before it reaches this middleware,
     * so the exception is read from the rendered response rather than caught.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $exception = self::renderedException($response);
        if (! $exception instanceof CustomerServiceAgentNotFoundException) {
            return $response;
        }

        Log::error('HelpScout agent not found', [
            'email' => $exception->email,
            'path' => $request->path(),
        ]);

        return new ApiErrorResponseDTO(
            type: ApiErrorTypeEnum::Forbidden,
            message: 'Your account is not linked to HelpScout. Contact admin.',
            status: Response::HTTP_FORBIDDEN,
        )->toJsonResponse();
    }

    private static function renderedException(Response $response): ?Throwable
    {
        return $response instanceof JsonResponse || $response instanceof IlluminateResponse
            ? $response->exception
            : null;
    }
}
