<?php

declare(strict_types=1);

namespace App\Presentation\Http\ContactForm\Controllers;

use App\Application\ContactSubmission\UseCases\SubmitContactFormUseCase;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Data\InvalidEnumValueException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Presentation\Http\Api\Responses\ContactSubmissionAcceptedResponseDTO;
use App\Presentation\Http\ContactForm\DTOs\ContactFormRequestDTO;
use App\Presentation\Http\ContactForm\Mappers\ContactSubmissionMapper;
use Illuminate\Http\Request;

final readonly class ContactFormController
{
    public function __construct(
        private ContactSubmissionMapper $mapper,
        private SubmitContactFormUseCase $useCase,
    ) {}

    /**
     * @throws DatabaseOperationFailedException On insert failure (permanent)
     * @throws DuplicateRecordException On unique constraint violation (permanent)
     * @throws ExternalServiceUnavailableException On transient database failure (retry)
     * @throws InvalidEnumValueException When enum values don't match expected values
     */
    public function __invoke(Request $request): ContactSubmissionAcceptedResponseDTO
    {
        $data = ContactFormRequestDTO::from($request);

        $submission = $this->mapper->toDomain($data, $request->ip() ?? '0.0.0.0');

        $result = $this->useCase->execute($submission);

        return ContactSubmissionAcceptedResponseDTO::from($result->submissionId);
    }
}
