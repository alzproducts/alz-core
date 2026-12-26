<?php

declare(strict_types=1);

namespace App\Application\Conversion\UseCases;

use App\Application\ClaimedActions\DTOs\FinishedWorkDTO;
use App\Application\ClaimedActions\Params\ClaimedActionParams;
use App\Application\ClaimedActions\Services\ClaimedActionRunnerService;
use App\Application\Contracts\ContactSubmission\ContactSubmissionActionRepositoryInterface;
use App\Application\Contracts\ContactSubmission\ContactSubmissionRepositoryInterface;
use App\Application\Conversion\Enums\AdPlatform;
use App\Application\Conversion\QuoteConversionDetailsDTO;
use App\Application\Conversion\Services\AdPlatformAdapterResolverService;
use App\Application\Conversion\Transformers\ConversionUploadTransformer;
use App\Domain\ContactSubmission\Enums\ActionType;
use App\Domain\ContactSubmission\Exceptions\ActionTypeMismatchException;
use App\Domain\Conversion\Enums\ConversionType;
use App\Domain\Conversion\Exceptions\UnsupportedConversionTypeException;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\PermanentApiFailure;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Data\AbstractDataException;
use App\Domain\Exceptions\Data\InsufficientDataException;
use App\Domain\Exceptions\Data\InvalidFormatException;
use App\Domain\Exceptions\Data\MalformedStoredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Psr\Log\LoggerInterface;

final readonly class ProcessQuoteConversionUseCase
{
    public function __construct(
        private ContactSubmissionRepositoryInterface $submissionRepository,
        private ContactSubmissionActionRepositoryInterface $actionRepository,
        private AdPlatformAdapterResolverService $adapterResolver,
        private ClaimedActionRunnerService $runner,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws ActionTypeMismatchException
     * @throws ExternalServiceUnavailableException
     * @throws PermanentApiFailure
     * @throws AbstractDataException
     * @throws UnsupportedConversionTypeException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function execute(string $submissionId, string $actionId, QuoteConversionDetailsDTO $details, AdPlatform $platform): void
    {
        $this->logger->info('Processing quote conversion', [
            ...self::logContext($submissionId, $actionId, $platform),
            'value' => $details->valueGbpExVat,
            'converted_at' => $details->rawConvertedAt,
        ]);

        $this->actionRepository->findActionType($actionId)?->mustBe(ActionType::QuoteIssued, $actionId);

        $this->runner->run(
            new ClaimedActionParams($this->actionRepository, $actionId, 'Quote conversion', self::logContext($submissionId, $actionId, $platform)),
            fn(): FinishedWorkDTO => $this->upload($submissionId, $details, $platform),
        );
    }

    /**
     * @throws ExternalServiceUnavailableException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws UnsupportedConversionTypeException
     * @throws RecordNotFoundException
     * @throws MalformedStoredDataException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws InsufficientDataException
     * @throws InvalidFormatException
     */
    private function upload(string $submissionId, QuoteConversionDetailsDTO $details, AdPlatform $platform): FinishedWorkDTO
    {
        $submission = $this->submissionRepository->findById($submissionId);
        $adapter = $this->adapterResolver->adapterFor($platform);

        $adapter->upload(
            ConversionType::QuoteIssued,
            ConversionUploadTransformer::forQuote($adapter->extractUnvalidatedClickId($submission->attribution), $submission, $details),
        );

        return new FinishedWorkDTO();
    }

    /**
     * @return array{submission_id: string, action_id: string, platform: string}
     */
    private static function logContext(string $submissionId, string $actionId, AdPlatform $platform): array
    {
        return ['submission_id' => $submissionId, 'action_id' => $actionId, 'platform' => $platform->value];
    }
}
