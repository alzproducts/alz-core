<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Controllers\Conversion;

use App\Application\Conversion\UseCases\SubmitQuoteConversionUseCase;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Data\InsufficientDataException;
use App\Domain\Exceptions\Data\MalformedStoredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Presentation\Http\Api\DTOs\QuoteConversionRequestDTO;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class QuoteConversionController
{
    public function __construct(
        private SubmitQuoteConversionUseCase $useCase,
    ) {}

    /**
     * @throws RecordNotFoundException
     * @throws InsufficientDataException
     * @throws DuplicateRecordException
     * @throws MalformedStoredDataException
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     */
    public function __invoke(QuoteConversionRequestDTO $request): JsonResponse
    {
        $this->useCase->execute(
            $request->submissionId,
            Money::exclusive($request->netValueGbp),
            CarbonImmutable::parse($request->convertedAt)->toDateTimeImmutable(),
        );

        return new JsonResponse(
            ['message' => 'Quote conversion queued'],
            Response::HTTP_ACCEPTED,
        );
    }
}
