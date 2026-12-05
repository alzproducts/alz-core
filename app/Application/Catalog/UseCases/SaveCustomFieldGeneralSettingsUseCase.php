<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\Commands\SaveCustomFieldGeneralSettingsCommand;
use App\Application\Contracts\Catalog\CustomFieldGeneralSettingsRepositoryInterface;
use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldGeneralSettingsField;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Uuid;
use Psr\Log\LoggerInterface;

final readonly class SaveCustomFieldGeneralSettingsUseCase
{
    public function __construct(
        private CustomFieldRepositoryInterface $customFieldRepository,
        private CustomFieldGeneralSettingsRepositoryInterface $generalSettingsRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(
        Uuid $internalId,
        SaveCustomFieldGeneralSettingsCommand $command,
    ): ConfiguredFieldDefinition {
        $this->logger->info('Saving custom field general settings', [
            'definition_internal_id' => $internalId->value,
            'fields_set' => \array_keys($command->valuesToSet),
            'fields_cleared' => \array_map(static fn(CustomFieldGeneralSettingsField $c): string => $c->value, $command->columnsToClear),
        ]);

        $this->generalSettingsRepository->save($internalId, $command);

        $this->logger->info('Saved custom field general settings', [
            'definition_internal_id' => $internalId->value,
        ]);

        return $this->customFieldRepository->findByInternalId($internalId);
    }
}
