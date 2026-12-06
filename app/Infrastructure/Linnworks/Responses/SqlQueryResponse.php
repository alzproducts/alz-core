<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Responses;

use App\Infrastructure\Linnworks\Support\PascalCaseMapper;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;

#[MapInputName(PascalCaseMapper::class)]
final class SqlQueryResponse extends Data
{
    /**
     * @param list<SqlQueryColumnResponse> $columns
     * @param list<array<string, mixed>> $results
     */
    public function __construct(
        public readonly bool $isError,
        public readonly int $totalResults,
        #[DataCollectionOf(SqlQueryColumnResponse::class)]
        public readonly array $columns,
        public readonly array $results,
    ) {}
}
