<?php

declare(strict_types=1);

namespace App\Domain\Catalog\CustomFields\ValueObjects;

use App\Domain\ValueObjects\Uuid;
use Webmozart\Assert\Assert;

final readonly class ConfiguredFieldDefinition
{
    public function __construct(
        public Uuid $internalId,
        public CustomFieldDefinition $base,
        public ?CustomFieldGeneralSettings $generalSettings,
        public ?ProductFieldSettings $productSettings,
    ) {
        Assert::true(
            $productSettings === null || $base->isProductField(),
            'ProductFieldSettings can only be attached to Product-type custom fields',
        );
    }

    public function isAdminOnly(): bool
    {
        return $this->generalSettings->adminOnly ?? false;
    }
}
