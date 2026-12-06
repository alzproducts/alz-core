<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Infrastructure;

use Override;
use Throwable;

final class ConfigurationNotFoundException extends AbstractInfrastructureException
{
    public function __construct(
        public readonly string $configName,
        ?Throwable $previous = null,
    ) {
        parent::__construct('Required configuration not found', 0, $previous);
    }

    #[Override]
    public function context(): array
    {
        return ['config_name' => $this->configName];
    }
}
