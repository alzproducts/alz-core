<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Api;

use Throwable;

final class CorruptApiKeyException extends PermanentApiFailure
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('API key store', 'Stored API key is corrupt or unreadable', $previous);
    }
}
