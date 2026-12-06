<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Domain\Linnworks\ValueObjects\LinnworksOrder;

/**
 * @extends RepositoryWriteInterface<LinnworksOrder>
 */
interface LinnworksOrderRepositoryInterface extends RepositoryWriteInterface {}
