<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Responses;

enum ApiErrorTypeEnum: string
{
    case Unauthorized = 'unauthorized';
    case Forbidden = 'forbidden';
    case ValidationError = 'validation_error';
    case NotFound = 'not_found';
    case PreconditionFailed = 'precondition_failed';
    case CipherCorrupted = 'cipher_corrupted';
    case Conflict = 'conflict';
    case MethodNotAllowed = 'method_not_allowed';
    case ServiceUnavailable = 'service_unavailable';
    case UpstreamError = 'upstream_error';
    case ServerError = 'server_error';
    case Error = 'error';
}
