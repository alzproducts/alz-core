<?php

declare(strict_types=1);

namespace App\Presentation\Http\HelpScout\Resources {
    final class NullableResource
    {
        public function __construct(private readonly int $id, private readonly ?string $color) {}

        /** @return array<string, mixed> */
        public function toArray(): array
        {
            return ['id' => $this->id, 'color' => $this->color];
        }
    }

    final class FilteredResource
    {
        public function __construct(private readonly int $id, private readonly ?string $color) {}

        /** @return array<string, mixed> */
        public function toArray(): array
        {
            return \array_filter(['id' => $this->id, 'color' => $this->color], static fn(mixed $value): bool => $value !== null);
        }
    }
}

namespace App\Infrastructure\Linnworks\Requests {
    final class NullableRequest
    {
        public function __construct(private readonly string $sku, private readonly ?string $rowId) {}

        /** @return array<string, string|null> */
        public function toArray(): array
        {
            if ($this->sku === '') {
                return $this->allFields();
            }

            $payload = ['Sku' => $this->sku];
            $payload['RowId'] = $this->rowId;

            return $payload;
        }

        /** @return array<string, string|null> */
        private function allFields(): array
        {
            return ['Sku' => $this->sku, 'RowId' => $this->rowId];
        }
    }

    final class GuardedRequest
    {
        public function __construct(private readonly string $sku, private readonly ?string $rowId) {}

        /** @return array<string, string> */
        public function toArray(): array
        {
            $payload = ['Sku' => $this->sku];

            if ($this->rowId !== null) {
                $payload['RowId'] = $this->rowId;
            }

            return $payload;
        }
    }
}

namespace App\Presentation\Http\Api\Resources {
    final class OtherResource
    {
        public function __construct(private readonly ?string $color) {}

        /** @return array<string, string|null> */
        public function toArray(): array
        {
            return ['color' => $this->color];
        }
    }
}
