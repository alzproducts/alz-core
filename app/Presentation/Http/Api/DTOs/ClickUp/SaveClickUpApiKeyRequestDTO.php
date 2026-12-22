<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\DTOs\ClickUp;

use Override;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Data;

final class SaveClickUpApiKeyRequestDTO extends Data
{
    public function __construct(
        #[Min(1), Max(500)]
        public readonly string $api_key,
        public readonly bool $dry_run = false,
    ) {}

    /**
     * Lets `dry_run` be sent as any boolean string, such as the query string's `true`, which the boolean rule refuses.
     *
     * @param array<array-key, mixed> $properties
     *
     * @return array<array-key, mixed>
     */
    #[Override]
    public static function prepareForPipeline(array $properties): array
    {
        return [...$properties, 'dry_run' => \filter_var($properties['dry_run'] ?? false, FILTER_VALIDATE_BOOLEAN)];
    }
}
