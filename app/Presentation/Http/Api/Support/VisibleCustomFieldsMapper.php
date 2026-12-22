<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Support;

use App\Application\Catalog\Services\AdminOnlyFieldLookupService;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\FieldAccess;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Illuminate\Http\Request;

/**
 * Drops the custom fields a caller may not read. Filters by name, never by the definition a
 * value is bound to: that can be a stale public duplicate of an admin-only field.
 */
final readonly class VisibleCustomFieldsMapper
{
    public function __construct(
        private AdminOnlyFieldLookupService $adminOnlyFieldLookup,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function filter(Request $request, CustomFieldItemType $itemType, CustomFieldValueList $fields): CustomFieldValueList
    {
        if ($fields->isEmpty() || RequestCallerMapper::fieldAccess($request) === FieldAccess::Unrestricted) {
            return $fields;
        }

        return $fields->withoutNames($this->adminOnlyFieldLookup->adminOnlyNames($itemType));
    }
}
