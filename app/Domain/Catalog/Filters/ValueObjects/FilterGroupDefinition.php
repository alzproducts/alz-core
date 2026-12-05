<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Filters\ValueObjects;

use Webmozart\Assert\Assert;

final readonly class FilterGroupDefinition
{
    public function __construct(
        public int $id,
        public string $title,
        public int $optionNo,
        public int $sortOrder,
    ) {
        Assert::greaterThan($id, 0, 'Filter group ID must be positive');
        Assert::notEmpty($title, 'Filter group title cannot be empty');
        Assert::greaterThan($optionNo, 0, 'Filter group optionNo must be positive');
    }
}
