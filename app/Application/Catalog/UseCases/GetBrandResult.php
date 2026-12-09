<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Domain\Catalog\Brand\Enums\BrandInclude;
use App\Domain\Catalog\Brand\ValueObjects\BrandView;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;

final readonly class GetBrandResult
{
    /**
     * @param list<BrandInclude> $includes
     * @param CustomFieldValueList|null $customFields The brand's custom fields visible to the caller
     * @param bool $description2Visible False when the `description_2` custom field is hidden from the caller
     */
    public function __construct(
        public BrandView $brand,
        public array $includes,
        public ?CustomFieldValueList $customFields,
        public bool $description2Visible,
    ) {}

    public function hasInclude(BrandInclude $include): bool
    {
        return \in_array($include, $this->includes, true);
    }
}
