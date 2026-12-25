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
     * @param list<string> $refusedKeys failed requests ShopWired certainly applied none of; any other failure may have been applied
     */
    public function __construct(
        public array $responses,
        public array $transportFailures = [],
        public array $refusedKeys = [],
    ) {}
}
