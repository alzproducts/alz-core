<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Controllers;

use App\Application\Catalog\UseCases\GetConfiguredFieldDefinitionUseCase;
use App\Application\Catalog\UseCases\ListConfiguredFieldDefinitionsUseCase;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Presentation\Http\Api\Resources\ConfiguredFieldDefinitionResource;
use Illuminate\Http\Resources\Json\ResourceCollection;

final readonly class CustomFieldDefinitionController
{
    public function __construct(
        private ListConfiguredFieldDefinitionsUseCase $listUseCase,
        private GetConfiguredFieldDefinitionUseCase $getUseCase,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function index(): ResourceCollection
    {
        /** @var list<ConfiguredFieldDefinition> $definitions */
        $definitions = $this->listUseCase->execute();

        return ConfiguredFieldDefinitionResource::collection($definitions);
    }

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function show(int $definitionId): ConfiguredFieldDefinitionResource
    {
        return new ConfiguredFieldDefinitionResource(
            $this->getUseCase->execute(IntId::from($definitionId)),
        );
    }
}
