<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use LogicException;
use Throwable;

final class InvalidConfigurationException extends LogicException
{
    public readonly string $detail;

    public function __construct(
        public readonly string $configKey,
        string $message = '',
        ?Throwable $previous = null,
    ) {
        $this->detail = $message;
        parent::__construct('Required configuration is missing or invalid', previous: $previous);
    }

    /**
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return \array_filter([
            'config_key' => $this->configKey,
            'detail' => $this->detail,
        ], static fn(string $value): bool => $value !== '');
    }
}
