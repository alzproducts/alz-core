<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired;

use App\Domain\Exceptions\Api\AbstractApiException;
use Illuminate\Http\Client\Response;

final readonly class PoolPostResult
{
    /**
     * @param array<string, Response> $responses
     * @param list<AbstractApiException> $transportFailures
     */
    public function __construct(
        public array $responses,
        public array $transportFailures = [],
    ) {}
}
