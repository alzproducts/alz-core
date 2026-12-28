<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Application\Linnworks\DTOs\ChannelSkuLinkDTO;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;

/**
 * @extends RepositoryWriteInterface<ChannelSkuLinkDTO>
 */
interface ChannelSkuLinkRepositoryInterface extends RepositoryWriteInterface
{
    /**
     * @param non-empty-list<ChannelSkuLinkDTO> $links
     *
     * @return int stored links deleted because the list no longer holds them
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function mirror(array $links): int;
}
