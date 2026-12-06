<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired;

/**
 * @internal
 */
trait ShopwiredRequestBuilderTrait
{
    /**
     * @template T
     *
     * @param list<list<T>> $batches
     * @param callable(list<T>): array<string, mixed> $formatter
     *
     * @return array<string, array{endpoint: string, data: array<string, mixed>}>
     */
    private static function buildPoolRequests(array $batches, string $endpoint, callable $formatter): array
    {
        $requests = [];

        foreach ($batches as $index => $batch) {
            $requests["batch_{$index}"] = [
                'endpoint' => $endpoint,
                'data' => $formatter($batch),
            ];
        }

        return $requests;
    }
}
