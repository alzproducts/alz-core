<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Clients\Traits;

trait MergesCustomFieldsTrait
{
    /**
     * @param array<string, mixed> $existing
     * @param array<string, string|int|bool|list<string>|list<int>|null> $newFields
     *
     * @return array<string, mixed>
     */
    private static function mergeCustomFields(array $existing, array $newFields): array
    {
        $merged = $existing;

        foreach ($newFields as $name => $value) {
            $merged[$name] = $value ?? '';
        }

        return $merged;
    }
}
