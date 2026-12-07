<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Contracts;

use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\Linnworks\Responses\SqlQueryResponse;

/**
 * @template TResult The typed result returned by mapResponse()
 */
interface LinnworksQueryInterface
{
    public function buildSql(): string;

    /**
     * @return TResult
     *
     * @throws InvalidApiResponseException
     */
    public function mapResponse(SqlQueryResponse $response): mixed;
}
