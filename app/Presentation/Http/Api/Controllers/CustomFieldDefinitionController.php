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
use App\Presentation\Http\Api\Support\RequestCallerMapper;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

final readonly class CustomFieldDefinitionController
{
    private const string RESOURCE_TYPE = 'custom_field_definition';

    public function __construct(
        private ListConfiguredFieldDefinitionsUseCase $listUseCase,
        private GetConfiguredFieldDefinitionUseCase $getUseCase,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function index(Request $request): ResourceCollection
    {
        /** @var list<ConfiguredFieldDefinition> $definitions */
        $definitions = $this->listUseCase->execute();
        $access = RequestCallerMapper::fieldAccess($request);

        return ConfiguredFieldDefinitionResource::collection(
            \array_values(\array_filter($definitions, $access->allows(...))),
        );
    }

    /**
     * @throws RecordNotFoundException When the definition is missing or hidden from the caller
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function show(int $definitionId, Request $request): ConfiguredFieldDefinitionResource
    {
        $definition = $this->getUseCase->execute(IntId::from($definitionId));

        // Same exception as a missing definition, so the caller cannot learn a hidden one exists.
        if (! RequestCallerMapper::fieldAccess($request)->allows($definition)) {
            throw new RecordNotFoundException(self::RESOURCE_TYPE, $definitionId);
        }

        return new ConfiguredFieldDefinitionResource($definition);
    }
}
