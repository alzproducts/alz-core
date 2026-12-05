<?php

declare(strict_types=1);

namespace App\Application\Shopwired\DTOs;

final readonly class WebhookDTO
{
    public function __construct(
        public int $id,
        public string $topic,
        public string $address,
        public bool $enabled,
        public bool $verified,
    ) {}

    public function isHealthy(): bool
    {
        return $this->enabled && $this->verified;
    }
}
