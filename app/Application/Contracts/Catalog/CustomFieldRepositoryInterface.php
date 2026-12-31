<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\Uuid;

interface CustomFieldRepositoryInterface
{
    /**
     * @return list<ConfiguredFieldDefinition>
     *
     * @throws DatabaseExceptionInterface
     */
    public function findByItemType(CustomFieldItemType $itemType): array;

    /**
     * @return list<ConfiguredFieldDefinition>
     *
     * @throws DatabaseExceptionInterface
     */
    public function findAll(): array;

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseExceptionInterface
     */
    public function findByExternalId(int $externalId): ConfiguredFieldDefinition;

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseExceptionInterface
     */
    public function findByInternalId(Uuid $internalId): ConfiguredFieldDefinition;
}
