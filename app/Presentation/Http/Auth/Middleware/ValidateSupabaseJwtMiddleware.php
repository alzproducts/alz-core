<?php

declare(strict_types=1);

namespace App\Presentation\Http\Auth\Middleware;

use App\Application\Auth\TestUserPersonaResolver;
use App\Application\Contracts\Access\AccessTokenVerifierInterface;
use App\Application\Contracts\Access\ConnectionPeerResolverInterface;
use App\Application\Contracts\Access\UserAccessRepositoryInterface;
use App\Domain\Access\Exceptions\InvalidAccessTokenException;
use App\Domain\Access\ValueObjects\AccessTokenClaims;
use App\Domain\Access\ValueObjects\AuthenticatedUser;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Guid;
use App\Presentation\Http\Api\Responses\ApiErrorResponseDTO;
use App\Presentation\Http\Api\Responses\ApiErrorTypeEnum;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Takes identity from the token but approval and role from the database, so a change to either
 * holds from the next request.
 */
final readonly class ValidateSupabaseJwtMiddleware
{
    private const string LOCAL_BYPASS_HEADER = 'X-Local-Bypass';

    public function __construct(
        private AccessTokenVerifierInterface $verifier,
        private ConnectionPeerResolverInterface $peerResolver,
        private UserAccessRepositoryInterface $userAccess,
    ) {}

    /**
     * @param Closure(Request): Response $next
     *
     * @throws RuntimeException If local bypass is enabled but persona not configured
     * @throws ExternalServiceUnavailableException When the signing keys or the database cannot be reached (rendered as 503)
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->shouldBypassAuth($request)) {
            return $this->handleLocalBypass($request, $next);
        }

        $token = $request->bearerToken();
        if (($token === null) || ($token === '')) {
            return $this->rejectMissingToken($request);
        }

        try {
            $claims = $this->verifier->verify($token);
        } catch (InvalidAccessTokenException $e) {
            $this->logInvalidToken($request, $e);

            return self::unauthorizedResponse('Invalid or expired token.');
        }

        return $this->enforceMfaAndAuthenticate($request, $next, $claims);
    }

    /**
     * @param Closure(Request): Response $next
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function enforceMfaAndAuthenticate(Request $request, Closure $next, AccessTokenClaims $claims): Response
    {
        if (\config()->boolean('services.supabase.require_mfa') && !$claims->isMfaVerified()) {
            return $this->rejectMfaRequired($request, $claims);
        }

        $access = $this->userAccess->accessForUser(new Guid($claims->userId));
        $request->attributes->set(AuthenticatedUser::REQUEST_ATTRIBUTE, $claims->toAuthenticatedUser($access));

        return $next($request);
    }

    private function rejectMissingToken(Request $request): Response
    {
        Log::channel('security')->warning('Missing authorization token', [
            'event' => 'api.auth.missing_token',
            'ip' => $request->ip(),
            'path' => $request->path(),
            'user_agent' => $request->userAgent(),
        ]);

        return self::unauthorizedResponse('Missing authorization token.');
    }

    private function rejectMfaRequired(Request $request, AccessTokenClaims $claims): Response
    {
        Log::channel('security')->warning('MFA not verified - AAL2 required', [
            'event' => 'api.auth.mfa_required',
            'user_id' => $claims->userId,
            'email' => $claims->email,
            'aal_level' => $claims->aal,
            'ip' => $request->ip(),
            'path' => $request->path(),
        ]);

        return (new ApiErrorResponseDTO(
            type: ApiErrorTypeEnum::Forbidden,
            message: 'MFA verification required.',
            status: Response::HTTP_FORBIDDEN,
        ))->toJsonResponse();
    }

    private function logInvalidToken(Request $request, InvalidAccessTokenException $e): void
    {
        Log::channel('security')->warning('Invalid JWT token', [
            'event' => 'api.auth.invalid_token',
            'ip' => $request->ip(),
            'path' => $request->path(),
            'user_agent' => $request->userAgent(),
            'error' => $e->getMessage(),
            ...$e->context(),
        ]);
    }

    private static function unauthorizedResponse(string $message): Response
    {
        return (new ApiErrorResponseDTO(
            type: ApiErrorTypeEnum::Unauthorized,
            message: $message,
            status: Response::HTTP_UNAUTHORIZED,
        ))->toJsonResponse();
    }

    private function shouldBypassAuth(Request $request): bool
    {
        if (\app()->environment() !== 'local') {
            return false;
        }

        return $this->isLocalhost($request) && $this->hasValidBypassCredentials($request);
    }

    /**
     * intentional: two checks. $request->ip() alone follows X-Forwarded-For because every proxy is
     * trusted. The peer alone would admit a tunnel or proxy on this machine relaying a remote client.
     */
    private function isLocalhost(Request $request): bool
    {
        $reportedAddress = $request->server('REMOTE_ADDR');
        $peer = $this->peerResolver->resolve(\is_string($reportedAddress) ? $reportedAddress : null);

        return self::isLoopbackAddress($peer) && self::isLoopbackAddress($request->ip());
    }

    private static function isLoopbackAddress(?string $address): bool
    {
        return ($address === '127.0.0.1') || ($address === '::1');
    }

    private function hasValidBypassCredentials(Request $request): bool
    {
        $bypassSecret = \config('services.supabase.local_bypass_secret');
        if (!\is_string($bypassSecret) || ($bypassSecret === '')) {
            return false;
        }

        $bypassHeader = $request->header(self::LOCAL_BYPASS_HEADER);
        if (!\is_string($bypassHeader) || !\hash_equals($bypassSecret, $bypassHeader)) {
            return false;
        }

        $testEmail = \config('services.supabase.local_test_email');

        return \is_string($testEmail) && ($testEmail !== '');
    }

    /**
     * @param Closure(Request): Response $next
     *
     * @throws RuntimeException If test email not in allow-list or env var not configured
     */
    private function handleLocalBypass(Request $request, Closure $next): Response
    {
        $testEmail = \config('services.supabase.local_test_email');
        \assert(\is_string($testEmail) && $testEmail !== '');

        $authenticatedUser = TestUserPersonaResolver::fromConfigValue(\config('local-development.test_user_personas'))
            ->resolve($testEmail);
        $this->logLocalBypass($request, $testEmail, $authenticatedUser);
        $request->attributes->set(AuthenticatedUser::REQUEST_ATTRIBUTE, $authenticatedUser);

        return $next($request);
    }

    private function logLocalBypass(Request $request, string $testEmail, AuthenticatedUser $authenticatedUser): void
    {
        Log::channel('security')->debug('Local auth bypass activated', [
            'event' => 'api.auth.local_bypass',
            'ip' => $request->ip(),
            'path' => $request->path(),
            'test_email' => $testEmail,
            'resolved_email' => $authenticatedUser->email,
            'user_id' => $authenticatedUser->id,
            'role' => $authenticatedUser->roleName,
        ]);
    }
}
