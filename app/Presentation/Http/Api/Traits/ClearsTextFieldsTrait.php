<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Traits;

use Override;

trait ClearsTextFieldsTrait
{
    /**
     * @return list<string>
     */
    abstract protected static function clearableFieldKeys(): array;

    /**
     * intentional: ConvertEmptyStringsToNull has made a cleared field null by now, and ShopWired is sent '' to clear one.
     *
     * @param array<array-key, mixed> $properties
     *
     * @return array<array-key, mixed>
     */
    #[Override]
    public static function prepareForPipeline(array $properties): array
    {
        $fields = $properties['fields'] ?? null;

        if (! \is_array($fields)) {
            return $properties;
        }

        foreach (static::clearableFieldKeys() as $key) {
            if (\array_key_exists($key, $fields)) {
                $fields[$key] ??= '';
            }
        }

        return [...$properties, 'fields' => $fields];
    }
}
