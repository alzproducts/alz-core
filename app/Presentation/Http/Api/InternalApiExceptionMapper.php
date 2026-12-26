<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api;

use App\Domain\Catalog\CustomFields\Exceptions\ProductSettingsNotApplicableException;
use App\Domain\Catalog\Product\Exceptions\ProductImageInUseException;
use App\Domain\ContactSubmission\Exceptions\InvalidActionStageException;
use App\Domain\ContactSubmission\Exceptions\OperationNotSupportedForSourceException;
use App\Domain\Exceptions\AbstractDomainException;
use App\Domain\Exceptions\Api\CorruptApiKeyException;
use App\Domain\Exceptions\Api\MissingApiKeyException;
use App\Domain\Exceptions\Api\PermanentApiFailure;
use App\Domain\Exceptions\Api\TransientApiFailure;
use App\Domain\Exceptions\Contracts\NotFoundExceptionInterface;
use App\Domain\Exceptions\Data\InsufficientDataException;
use App\Domain\Exceptions\Data\InvalidSkuException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\Infrastructure\LockAcquisitionException;
use App\Domain\Exceptions\Inventory\InvalidTemplateException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Presentation\Http\Api\Responses\ApiErrorResponseDTO;
use App\Presentation\Http\Api\Responses\ApiErrorTypeEnum;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Spatie\LaravelData\Exceptions\CannotCastDate;
use Spatie\LaravelData\Exceptions\CannotCreateData;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

final class InternalApiExceptionMapper
{
    public static function render(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->expectsJson() || ! $request->is('api/*')) {
            return null;
        }

        $status = self::statusCode($e);

        $response = (new ApiErrorResponseDTO(
            type: self::errorType($e, $status),
            message: self::message($e, $status),
            status: $status,
            errors: self::validationErrors($e),
        ))->toJsonResponse();

        if ($e instanceof HttpExceptionInterface) {
            $response->headers->add($e->getHeaders());
        }

        return $response;
    }

    private static function statusCode(Throwable $e): int
    {
        return self::domainStatusCode($e)
            ?? self::frameworkStatusCode($e)
            ?? Response::HTTP_INTERNAL_SERVER_ERROR;
    }

    private static function domainStatusCode(Throwable $e): ?int
    {
        return self::requestOutcomeStatusCode($e) ?? self::failureStatusCode($e);
    }

    private static function requestOutcomeStatusCode(Throwable $e): ?int
    {
        return match (true) {
            self::isValidationException($e) => Response::HTTP_UNPROCESSABLE_ENTITY,
            $e instanceof NotFoundExceptionInterface => Response::HTTP_NOT_FOUND,
            default => null,
        };
    }

    private static function failureStatusCode(Throwable $e): ?int
    {
        return match (true) {
            $e instanceof InvalidActionStageException,
            $e instanceof OperationNotSupportedForSourceException,
            $e instanceof ProductImageInUseException,
            $e instanceof DuplicateRecordException => Response::HTTP_CONFLICT,
            $e instanceof TransientApiFailure,
            $e instanceof LockAcquisitionException => Response::HTTP_SERVICE_UNAVAILABLE,
            $e instanceof MissingApiKeyException,
            $e instanceof CorruptApiKeyException => Response::HTTP_PRECONDITION_FAILED,
            $e instanceof PermanentApiFailure => Response::HTTP_BAD_GATEWAY,
            $e instanceof AbstractDomainException => Response::HTTP_INTERNAL_SERVER_ERROR,
            default => null,
        };
    }

    private static function frameworkStatusCode(Throwable $e): ?int
    {
        return match (true) {
            $e instanceof CannotCreateData,
            $e instanceof ValidationException => Response::HTTP_UNPROCESSABLE_ENTITY,
            $e instanceof NotFoundHttpException => Response::HTTP_NOT_FOUND,
            $e instanceof MethodNotAllowedHttpException => Response::HTTP_METHOD_NOT_ALLOWED,
            $e instanceof HttpException => $e->getStatusCode(),
            default => null,
        };
    }

    private static function errorType(Throwable $e, int $status): ApiErrorTypeEnum
    {
        return self::errorTypeFromException($e) ?? self::errorTypeFromStatus($status);
    }

    private static function errorTypeFromException(Throwable $e): ?ApiErrorTypeEnum
    {
        if (self::isValidationException($e)) {
            return ApiErrorTypeEnum::ValidationError;
        }

        if ($e instanceof NotFoundExceptionInterface || $e instanceof NotFoundHttpException) {
            return ApiErrorTypeEnum::NotFound;
        }

        return self::errorTypeFromExceptionInstance($e);
    }

    private static function errorTypeFromExceptionInstance(Throwable $e): ?ApiErrorTypeEnum
    {
        return match (true) {
            $e instanceof InvalidActionStageException,
            $e instanceof OperationNotSupportedForSourceException,
            $e instanceof ProductImageInUseException,
            $e instanceof DuplicateRecordException => ApiErrorTypeEnum::Conflict,
            $e instanceof TransientApiFailure,
            $e instanceof LockAcquisitionException => ApiErrorTypeEnum::ServiceUnavailable,
            $e instanceof CorruptApiKeyException => ApiErrorTypeEnum::CipherCorrupted,
            $e instanceof MissingApiKeyException => ApiErrorTypeEnum::PreconditionFailed,
            $e instanceof PermanentApiFailure => ApiErrorTypeEnum::UpstreamError,
            $e instanceof MethodNotAllowedHttpException => ApiErrorTypeEnum::MethodNotAllowed,
            default => null,
        };
    }

    private static function isValidationException(Throwable $e): bool
    {
        return $e instanceof ValidationFailedException
            || $e instanceof InvalidSkuException
            || $e instanceof InvalidTemplateException
            || $e instanceof MissingRequiredDataException
            || $e instanceof InsufficientDataException
            || $e instanceof ProductSettingsNotApplicableException
            || $e instanceof ValidationException
            || $e instanceof CannotCreateData
            || $e instanceof CannotCastDate;
    }

    private static function errorTypeFromStatus(int $status): ApiErrorTypeEnum
    {
        return match (true) {
            $status === Response::HTTP_UNAUTHORIZED => ApiErrorTypeEnum::Unauthorized,
            $status === Response::HTTP_FORBIDDEN => ApiErrorTypeEnum::Forbidden,
            $status >= 500 => ApiErrorTypeEnum::ServerError,
            default => ApiErrorTypeEnum::Error,
        };
    }

    private static function message(Throwable $e, int $status): string
    {
        $fixedMessage = self::fixedSafeMessage($e);
        if ($fixedMessage !== null) {
            return $fixedMessage;
        }

        if ($e instanceof ValidationFailedException) {
            return $e->reason;
        }

        if ($e instanceof AbstractDomainException || $e instanceof HttpException || $e instanceof ValidationException) {
            return $e->getMessage();
        }

        return $status >= Response::HTTP_INTERNAL_SERVER_ERROR
            ? 'An unexpected error occurred.'
            : $e->getMessage();
    }

    private static function fixedSafeMessage(Throwable $e): ?string
    {
        if ($e instanceof NotFoundExceptionInterface) {
            return null;
        }

        return match (true) {
            $e instanceof TransientApiFailure,
            $e instanceof LockAcquisitionException => 'The service is temporarily unavailable. Please try again shortly.',
            $e instanceof MissingApiKeyException => null,
            $e instanceof CorruptApiKeyException => 'Your stored API key cannot be read. Please re-paste it in Settings.',
            $e instanceof PermanentApiFailure => 'An upstream service encountered an error.',
            $e instanceof DuplicateRecordException => 'A conflicting record already exists.',
            $e instanceof CannotCreateData,
            $e instanceof CannotCastDate => 'The request data could not be processed.',
            default => null,
        };
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function validationErrors(Throwable $e): ?array
    {
        if ($e instanceof ValidationException) {
            /** @var array<string, mixed> */
            return $e->errors();
        }

        if ($e instanceof ValidationFailedException && $e->context !== []) {
            return $e->context;
        }

        if ($e instanceof ProductSettingsNotApplicableException || $e instanceof InvalidTemplateException || $e instanceof ProductImageInUseException) {
            return $e->context();
        }

        return null;
    }
}
