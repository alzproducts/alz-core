<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldDefinition;

/**
 * @extends RepositoryWriteInterface<CustomFieldDefinition>
 */
interface CustomFieldDefinitionRepositoryInterface extends RepositoryWriteInterface {}
