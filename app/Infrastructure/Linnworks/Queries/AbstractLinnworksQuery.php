<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Queries;

use App\Infrastructure\Linnworks\Contracts\LinnworksQueryInterface;
use App\Infrastructure\Linnworks\Support\SqlQueryBuilder;

/**
 * @template TResult
 *
 * @implements LinnworksQueryInterface<TResult>
 */
abstract readonly class AbstractLinnworksQuery implements LinnworksQueryInterface
{
    final public function buildSql(): string
    {
        return SqlQueryBuilder::withIsolationLevel($this->buildQueryBody());
    }

    abstract protected function buildQueryBody(): string;
}
