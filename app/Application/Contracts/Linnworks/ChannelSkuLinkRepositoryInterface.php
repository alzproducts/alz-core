<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Application\Linnworks\DTOs\ChannelSkuLinkDTO;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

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
     * @throws DatabaseExceptionInterface
     */
    public function mirror(array $links): int;
}
