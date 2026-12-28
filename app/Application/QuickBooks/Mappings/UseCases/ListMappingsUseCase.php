<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\Mappings\UseCases;

use App\Application\Contracts\QuickBooks\QuickBooksMappingRepositoryInterface;
use App\Application\Contracts\QuickBooks\QuickBooksRealmInterface;
use App\Application\QuickBooks\Mappings\DTOs\MappingDTO;
use App\Application\QuickBooks\Mappings\DTOs\MappingStatusDTO;
use App\Application\QuickBooks\Mappings\Results\MappingListResult;
use App\Application\QuickBooks\OrderSync\Enums\MappingState;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use Psr\Log\LoggerInterface;

final readonly class ListMappingsUseCase
{
    public function __construct(
        private QuickBooksMappingRepositoryInterface $mappings,
        private QuickBooksRealmInterface $realm,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseExceptionInterface
     */
    public function execute(): MappingListResult
    {
        $this->logger->info('Listing QuickBooks mappings');
        $realmId = $this->realm->realmId();
        $rows = \array_map(
            static fn(MappingDTO $row): MappingStatusDTO => new MappingStatusDTO($row, MappingState::of($row, $realmId)),
            $this->mappings->all(),
        );
        $this->logger->info('Listed QuickBooks mappings', ['count' => \count($rows)]);

        return new MappingListResult($rows);
    }
}
