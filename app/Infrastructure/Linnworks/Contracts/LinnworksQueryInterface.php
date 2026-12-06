<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Contracts;

use App\Infrastructure\Linnworks\Responses\SqlQueryResponse;

/**
 * @template TResult The typed result returned by mapResponse()
 */
interface LinnworksQueryInterface
{
    public function buildSql(): string;

    /**
     * @return TResult
     */
    public function mapResponse(SqlQueryResponse $response): mixed;
}
