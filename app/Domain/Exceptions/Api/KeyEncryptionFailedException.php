<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Api;

use Throwable;

final class KeyEncryptionFailedException extends PermanentApiFailure
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('key encryption', 'API key encryption failed', $previous);
    }
}
