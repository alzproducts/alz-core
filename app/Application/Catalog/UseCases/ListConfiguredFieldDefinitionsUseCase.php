<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Domain\Catalog\CustomFields\Enums\FieldAccess;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Psr\Log\LoggerInterface;

final readonly class ListConfiguredFieldDefinitionsUseCase
{
    public function __construct(
        private CustomFieldRepositoryInterface $customFieldRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return list<ConfiguredFieldDefinition>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(FieldAccess $access): array
    {
        $this->logger->info('Listing custom field definitions');

        $definitions = \array_values(\array_filter(
            $this->customFieldRepository->findAll(),
            $access->allows(...),
        ));

        $this->logger->info('Listed custom field definitions', [
            'count' => \count($definitions),
        ]);

        return $definitions;
    }
}
