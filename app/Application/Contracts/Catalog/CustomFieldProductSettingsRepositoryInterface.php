<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\Commands\SaveCustomFieldProductSettingsCommand;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\Uuid;

interface CustomFieldProductSettingsRepositoryInterface
{
    /**
     * @throws DatabaseExceptionInterface
     */
    public function save(Uuid $definitionInternalId, SaveCustomFieldProductSettingsCommand $command): void;
}
