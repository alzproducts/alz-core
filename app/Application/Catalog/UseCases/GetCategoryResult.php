<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Domain\Catalog\Category\Enums\CategoryInclude;
use App\Domain\Catalog\Category\ValueObjects\CategoryView;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;

final readonly class GetCategoryResult
{
    /**
     * @param list<CategoryInclude> $includes
     * @param CustomFieldValueList|null $customFields The category's custom fields visible to the caller
     */
    public function __construct(
        public CategoryView $category,
        public array $includes,
        public ?CustomFieldValueList $customFields,
    ) {}

    public function hasInclude(CategoryInclude $include): bool
    {
        return \in_array($include, $this->includes, true);
    }
}
