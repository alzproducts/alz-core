<?php

declare(strict_types=1);

namespace App\Presentation\Http\Middleware;

use App\Application\Catalog\Services\AdminOnlyFieldLookupService;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\FieldAccess;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Presentation\Http\Api\Support\RequestCallerMapper;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use TypeError;
use ValueError;

/**
 * Rejects a product route that writes an admin-only custom field through a queued sync
 * before anything is queued: the queued job runs with no caller, so it cannot check.
 *
 * MUST run AFTER ValidateSupabaseJwtMiddleware: with no authenticated user on the
 * request, every admin-only field is rejected.
 */
final readonly class EnsureQueuedCustomFieldsWritableMiddleware
{
    public function __construct(
        private AdminOnlyFieldLookupService $adminOnlyFieldLookup,
    ) {}

    public static function using(QueuedCustomFieldWriteEnum $write): string
    {
        return self::class . ':' . $write->value;
    }

    /**
     * @param Closure(Request): Response $next
     *
     * @throws ValueError When the route's write parameter names no QueuedCustomFieldWriteEnum
     * @throws TypeError When the route's write parameter names no QueuedCustomFieldWriteEnum
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function handle(Request $request, Closure $next, string $write): Response
    {
        $adminOnlyField = RequestCallerMapper::fieldAccess($request) === FieldAccess::Unrestricted
            ? null
            : $this->adminOnlyFieldLookup->firstAdminOnlyName(
                CustomFieldItemType::Product,
                QueuedCustomFieldWriteEnum::from($write)->fieldNames($request),
            );

        return $adminOnlyField === null
            ? $next($request)
            : EnsureCustomFieldsWritableMiddleware::reject($request, $adminOnlyField);
    }
}
