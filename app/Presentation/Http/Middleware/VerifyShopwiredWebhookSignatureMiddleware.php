<?php

declare(strict_types=1);

namespace App\Presentation\Http\Middleware;

use App\Presentation\Http\Api\Responses\ApiErrorResponseDTO;
use App\Presentation\Http\Api\Responses\ApiErrorTypeEnum;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

final readonly class VerifyShopwiredWebhookSignatureMiddleware
{
    /**
     * @param Closure(Request): Response $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $secret = $this->resolveWebhookSecret();
        if ($secret === null) {
            return new ApiErrorResponseDTO(
                type: ApiErrorTypeEnum::ServerError,
                message: 'Webhook secret not configured',
                status: Response::HTTP_INTERNAL_SERVER_ERROR,
            )->toJsonResponse();
        }

        $signatureError = $this->validateSignature($request, $secret);
        if ($signatureError !== null) {
            return $signatureError;
        }

        return $this->handleVerificationOrContinue($request, $next, $secret);
    }

    private function resolveWebhookSecret(): ?string
    {
        $secret = \config('shopwired.webhook_secret');
        if (! \is_string($secret) || $secret === '') {
            Log::critical('ShopWired webhook secret not configured');

            return null;
        }

        return $secret;
    }

    private function validateSignature(Request $request, string $secret): ?JsonResponse
    {
        $signature = $request->header('X-ShopWired-Signature');
        if (! \is_string($signature) || $signature === '') {
            Log::warning('ShopWired webhook missing signature header', ['ip' => $request->ip()]);

            return self::forbidden('Missing signature');
        }

        $expectedSignature = \hash_hmac('sha256', $request->getContent(), $secret);
        if (! \hash_equals($expectedSignature, $signature)) {
            Log::warning('ShopWired webhook signature mismatch', ['ip' => $request->ip()]);

            return self::forbidden('Invalid signature');
        }

        return null;
    }

    private static function forbidden(string $message): JsonResponse
    {
        return new ApiErrorResponseDTO(
            type: ApiErrorTypeEnum::Forbidden,
            message: $message,
            status: Response::HTTP_FORBIDDEN,
        )->toJsonResponse();
    }

    /**
     * @param Closure(Request): Response $next
     */
    private function handleVerificationOrContinue(Request $request, Closure $next, string $secret): Response
    {
        /** @var mixed $verificationToken */
        $verificationToken = $request->input('verificationToken');

        if (\is_string($verificationToken) && $verificationToken !== '') {
            $hashedToken = \hash_hmac('sha256', $verificationToken, $secret);

            return new Response($hashedToken, Response::HTTP_OK, ['Content-Type' => 'text/plain']);
        }

        return $next($request);
    }
}
