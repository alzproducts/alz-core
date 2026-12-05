<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks;

use App\Domain\Exceptions\Api\InvalidApiRequestException;
use Illuminate\Support\Facades\Log;
use JsonException;

final class LinnworksParamConverter
{
    private const string SERVICE_NAME = 'Linnworks';

    /**
     * @param array<string, scalar|array<mixed>|null> $params
     *
     * @return array<string, string|int|float>
     *
     * @throws InvalidApiRequestException
     */
    public static function convertToFormParams(array $params, string $endpoint): array
    {
        $formParams = [];

        foreach ($params as $key => $value) {
            if ($value === null) {
                continue;
            }

            $formParams[$key] = match (true) {
                \is_array($value) => self::jsonEncodeParam($key, $value, $endpoint),
                \is_bool($value) => $value ? 'true' : 'false',
                \is_int($value), \is_float($value) => $value,
                \is_string($value) => $value,
            };
        }

        return $formParams;
    }

    /**
     * @param array<mixed> $value
     *
     * @throws InvalidApiRequestException
     */
    private static function jsonEncodeParam(string $key, array $value, string $endpoint): string
    {
        try {
            return \json_encode($value, \JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            Log::error(self::SERVICE_NAME . ' failed to serialize form parameter', [
                'endpoint' => $endpoint,
                'parameter' => $key,
                'error' => $e->getMessage(),
            ]);

            throw new InvalidApiRequestException(
                self::SERVICE_NAME,
                "Parameter '{$key}' could not be serialized: " . $e->getMessage(),
                $e,
            );
        }
    }
}
