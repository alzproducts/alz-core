<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\DTOs;

use App\Domain\Catalog\Product\Enums\ProductInclude;
use App\Presentation\Http\Api\Traits\ValidatesIncludesTrait;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Support\Validation\ValidationContext;

final class ShowProductRequestDTO extends Data
{
    use ValidatesIncludesTrait;

    public function __construct(
        #[Nullable, StringType]
        public readonly ?string $include = null,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(ValidationContext $context): array
    {
        return [
            'include' => self::includeRules(),
        ];
    }

    /**
     * @return list<string>
     */
    public static function allowedIncludes(): array
    {
        return \array_values(\array_map(
            static fn(ProductInclude $case): string => $case->value,
            \array_filter(
                ProductInclude::cases(),
                static fn(ProductInclude $case): bool => $case !== ProductInclude::Variations,
            ),
        ));
    }

    protected function includeParameter(): ?string
    {
        return $this->include;
    }
}
