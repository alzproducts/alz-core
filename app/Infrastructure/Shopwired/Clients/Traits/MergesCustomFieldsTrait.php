<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Clients\Traits;

use App\Infrastructure\Shopwired\CustomFields\ClearedCustomField;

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
            $merged[$name] = ClearedCustomField::isRequestedBy($value) ? ClearedCustomField::WIRE_VALUE : $value;
        }

        return $merged;
    }
}
