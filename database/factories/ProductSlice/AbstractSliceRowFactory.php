<?php

declare(strict_types=1);

namespace Database\Factories\ProductSlice;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * @template TModel of Model
 *
 * @extends Factory<TModel>
 */
abstract class AbstractSliceRowFactory extends Factory
{
    public const string BASE_TIMESTAMP = '2026-01-01 00:00:00';

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    final public function row(array $overrides = []): array
    {
        $row = [];

        foreach ($this->raw($overrides) as $column => $value) {
            $row[(string) $column] = $value;
        }

        return $row;
    }

    /**
     * @param array<array-key, mixed> $attributes
     */
    final protected static function stringAttribute(array $attributes, string $key): string
    {
        $value = $attributes[$key] ?? null;

        return \is_scalar($value) ? (string) $value : '';
    }

    final protected function phrase(int $words): string
    {
        $phrase = [];

        for ($n = 0; $n < $words; ++$n) {
            $phrase[] = $this->faker->word();
        }

        return \implode(' ', $phrase);
    }
}
