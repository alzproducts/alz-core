<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Resources;

use App\Application\Catalog\Services\AdminOnlyFieldLookupService;
use App\Application\Catalog\UseCases\GetBrandResult;
use App\Domain\Catalog\Brand\Enums\BrandInclude;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\FieldAccess;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Presentation\Http\Api\Support\RequestCallerMapper;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @mixin GetBrandResult
 */
final class BrandDetailResource extends JsonResource
{
    private const string DESCRIPTION_2_FIELD = 'description_2';

    public function __construct(
        GetBrandResult $result,
        private readonly AdminOnlyFieldLookupService $adminOnlyFieldLookup,
        private readonly CustomFieldValueList $visibleCustomFields,
    ) {
        parent::__construct($result);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function toArray(Request $request): array
    {
        /** @var GetBrandResult $result */
        $result = $this->resource;
        $brand = $result->brand;

        $data = BrandResource::baseFields($brand);

        if ($result->hasInclude(BrandInclude::Description)) {
            $data['description'] = $brand->description;
            if ($this->isDescription2VisibleTo(RequestCallerMapper::fieldAccess($request))) {
                $data['description2'] = $brand->description2;
            }
        }

        if ($result->hasInclude(BrandInclude::CustomFields) && $brand->customFields !== null) {
            $data['custom_fields'] = CustomFieldValueResource::collection(
                $this->visibleCustomFields->toList(),
            )->resolve($request);
        }

        return $data;
    }

    /**
     * `description_2` is a brand custom field served as `description2` outside `custom_fields`.
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function isDescription2VisibleTo(FieldAccess $access): bool
    {
        return $access === FieldAccess::Unrestricted
            || $this->adminOnlyFieldLookup->firstAdminOnlyName(CustomFieldItemType::Brand, [self::DESCRIPTION_2_FIELD]) === null;
    }
}
