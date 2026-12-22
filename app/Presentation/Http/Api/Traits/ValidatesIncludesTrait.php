<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Traits;

use Closure;

trait ValidatesIncludesTrait
{
    /**
     * @return list<string>
     */
    abstract public static function allowedIncludes(): array;

    abstract protected function includeParameter(): ?string;

    /**
     * @return array{string, string, Closure}
     */
    public static function includeRules(): array
    {
        return ['nullable', 'string', static function (string $attribute, mixed $value, Closure $fail): void {
            if (! \is_string($value)) {
                return;
            }

            $requested = \array_map('trim', \explode(',', $value));
            $allowed = self::allowedIncludes();
            $invalid = \array_diff($requested, $allowed);

            if ($invalid !== []) {
                $fail('The selected include is invalid. Allowed: ' . \implode(', ', $allowed) . '.');
            }
        }];
    }

    /**
     * @return list<string>
     */
    public function validatedIncludes(): array
    {
        $include = $this->includeParameter();

        if ($include === null || $include === '') {
            return [];
        }

        return \array_map('trim', \explode(',', $include));
    }
}
