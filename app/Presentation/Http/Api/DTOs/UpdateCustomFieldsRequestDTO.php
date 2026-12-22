<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\DTOs;

use Illuminate\Validation\Validator;
use Spatie\LaravelData\Data;

final class UpdateCustomFieldsRequestDTO extends Data
{
    /**
     * @param array<string, string|int|bool|list<string>|list<int>|null> $custom_fields Field name => value pairs
     */
    public function __construct(
        public readonly array $custom_fields,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'custom_fields' => ['required', 'array', 'min:1'],
        ];
    }

    /**
     * PHP casts a numeric key such as "2024" to int, but custom-field names are strings.
     */
    public static function withValidator(Validator $validator): void
    {
        $validator->after(static function (Validator $validator): void {
            $fields = $validator->getValue('custom_fields');

            if (! \is_array($fields)) {
                return;
            }

            foreach (\array_filter(\array_keys($fields), \is_int(...)) as $name) {
                $validator->errors()->add('custom_fields', "The field name '{$name}' must not be numeric.");
            }
        });
    }
}
