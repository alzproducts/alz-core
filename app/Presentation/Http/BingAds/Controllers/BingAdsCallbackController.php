<?php

declare(strict_types=1);

namespace App\Presentation\Http\BingAds\Controllers;

use App\Application\BingAds\Results\BingAdsCallbackResult;
use App\Application\BingAds\UseCases\CompleteBingAdsConnectionUseCase;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\KeyEncryptionFailedException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Presentation\Http\BingAds\DTOs\BingAdsCallbackRequestDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * @throws AuthenticationExpiredException
 * @throws ExternalServiceUnavailableException
 * @throws InvalidApiResponseException
 * @throws DatabaseOperationFailedException
 * @throws DuplicateRecordException
 * @throws KeyEncryptionFailedException
 */
final readonly class BingAdsCallbackController
{
    public function __construct(
        private CompleteBingAdsConnectionUseCase $useCase,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws KeyEncryptionFailedException
     */
    public function __invoke(Request $request): Response
    {
        $query = BingAdsCallbackRequestDTO::fromQuery($request);

        $outcome = $this->useCase->execute($query->state, $query->code);

        return $outcome === BingAdsCallbackResult::Connected
            ? self::text('Bing Ads connected. You can close this window.', Response::HTTP_OK)
            : self::text('Invalid Bing Ads callback.', Response::HTTP_BAD_REQUEST);
    }

    private static function text(string $body, int $status): Response
    {
        return new Response($body, $status, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
