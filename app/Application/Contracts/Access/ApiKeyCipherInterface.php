<?php

declare(strict_types=1);

namespace App\Application\Contracts\Access;

use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\Api\CorruptApiKeyException;
use App\Domain\Exceptions\Api\KeyEncryptionFailedException;

interface ApiKeyCipherInterface
{
    /**
     * @throws KeyEncryptionFailedException
     */
    public function encrypt(ApiKeyToken $token): string;

    /**
     * @throws CorruptApiKeyException
     */
    public function decrypt(string $ciphertext): ApiKeyToken;
}
