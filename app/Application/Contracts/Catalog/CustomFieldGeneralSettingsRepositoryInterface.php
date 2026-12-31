<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\Commands\SaveCustomFieldGeneralSettingsCommand;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\Uuid;

interface CustomFieldGeneralSettingsRepositoryInterface
{
    /**
     * @throws DatabaseExceptionInterface
     */
    public function save(Uuid $definitionInternalId, SaveCustomFieldGeneralSettingsCommand $command): void;
}
