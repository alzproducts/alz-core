<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Domain\Catalog\CustomFields\Enums\FieldAccess;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

final readonly class GetConfiguredFieldDefinitionUseCase
{
    private const string RESOURCE_TYPE = 'custom_field_definition';

    public function __construct(
        private CustomFieldRepositoryInterface $customFieldRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws RecordNotFoundException When the definition is missing or hidden from the caller's role
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(IntId $definitionExternalId, FieldAccess $access): ConfiguredFieldDefinition
    {
        $this->logger->info('Getting custom field definition', [
            'definition_id' => $definitionExternalId->value,
        ]);

        $definition = $this->customFieldRepository->findByExternalId($definitionExternalId->value);

        if (! $access->allows($definition)) {
            throw new RecordNotFoundException(self::RESOURCE_TYPE, $definitionExternalId->value);
        }

        $this->logger->info('Got custom field definition', [
            'definition_id' => $definitionExternalId->value,
            'name' => $definition->base->name,
        ]);

        return $definition;
    }
}
