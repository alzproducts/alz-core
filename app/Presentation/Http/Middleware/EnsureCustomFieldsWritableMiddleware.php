<?php

declare(strict_types=1);

namespace App\Presentation\Http\Middleware;

use App\Application\Catalog\Services\AdminOnlyFieldLookupService;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\FieldAccess;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Presentation\Http\Api\Responses\ApiErrorResponseDTO;
use App\Presentation\Http\Api\Responses\ApiErrorTypeEnum;
use App\Presentation\Http\Api\Support\RequestCallerMapper;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use TypeError;
use ValueError;

/**
 * Rejects a custom-field write naming an admin-only field before the controller, and so
 * before any ShopWired call. Checks the raw submitted names: the value factory drops
 * nulls, so a check on typed values would let a caller clear an admin-only field.
 *
 * MUST run AFTER ValidateSupabaseJwtMiddleware: with no authenticated user on the
 * request, every admin-only field is rejected.
 */
final readonly class EnsureCustomFieldsWritableMiddleware
{
    public function __construct(
        private AdminOnlyFieldLookupService $adminOnlyFieldLookup,
    ) {}

    public static function using(CustomFieldItemType $itemType): string
    {
        return self::class . ':' . $itemType->value;
    }

    /**
     * @param Closure(Request): Response $next
     *
     * @throws ValueError When the route's item-type parameter names no CustomFieldItemType
     * @throws TypeError When the route's item-type parameter names no CustomFieldItemType
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function handle(Request $request, Closure $next, string $itemType): Response
    {
        $adminOnlyField = $this->firstAdminOnlyField($request, CustomFieldItemType::from($itemType));

        return $adminOnlyField === null ? $next($request) : self::reject($request, $adminOnlyField);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function firstAdminOnlyField(Request $request, CustomFieldItemType $itemType): ?string
    {
        $fields = $request->input('custom_fields');

        if (! \is_array($fields) || RequestCallerMapper::fieldAccess($request) === FieldAccess::Unrestricted) {
            return null;
        }

        // PHP casts a numeric key such as "123" to int; definition names are strings.
        return $this->adminOnlyFieldLookup->firstAdminOnlyName($itemType, \array_map(\strval(...), \array_keys($fields)));
    }

    private static function reject(Request $request, string $adminOnlyField): Response
    {
        EnsureRoleTierMiddleware::logRejection($request, RequestCallerMapper::user($request), ['field' => $adminOnlyField]);

        return (new ApiErrorResponseDTO(
            type: ApiErrorTypeEnum::Forbidden,
            message: 'Insufficient role.',
            status: Response::HTTP_FORBIDDEN,
        ))->toJsonResponse();
    }
}
