<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Contracts\Catalog\VariationQueryRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Psr\Log\LoggerInterface;

final readonly class ListDefaultSupplierNamesUseCase
{
    public function __construct(
        private VariationQueryRepositoryInterface $variationRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return list<string>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(): array
    {
        $this->logger->info('Listing default supplier names');

        $names = $this->variationRepository->defaultSupplierNames();

        $this->logger->info('Listed default supplier names', ['returned' => \count($names)]);

        return $names;
    }
}
