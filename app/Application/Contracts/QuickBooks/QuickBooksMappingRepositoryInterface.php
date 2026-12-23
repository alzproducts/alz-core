<?php

declare(strict_types=1);

namespace App\Application\Contracts\QuickBooks;

use App\Application\QuickBooks\Mappings\DTOs\MappingDTO;
use App\Application\QuickBooks\Mappings\DTOs\MappingPickDTO;
use App\Application\QuickBooks\Mappings\DTOs\ResolvedMappingRefsDTO;
use App\Application\QuickBooks\OrderSync\Enums\MappingKey;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface QuickBooksMappingRepositoryInterface
{
    /**
     * @return list<MappingKey>
     *
     * @throws DatabaseExceptionInterface
     */
    public function unresolvedKeys(string $realmId): array;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function resolvedRefs(string $realmId): ResolvedMappingRefsDTO;

    /**
     * @return list<MappingDTO>
     *
     * @throws DatabaseExceptionInterface
     */
    public function all(): array;

    /**
     * @throws DatabaseExceptionInterface
     * @throws RecordNotFoundException
     */
    public function record(MappingPickDTO $pick): void;
}
