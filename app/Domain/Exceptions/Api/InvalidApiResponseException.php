<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Api;

use Override;
use Throwable;

final class InvalidApiResponseException extends PermanentApiFailure
{
    private const string SUMMARY = 'API response validation failed';

    public readonly string $detail;

    public function __construct(
        string $serviceName,
        ?string $message = null,
        ?Throwable $previous = null,
    ) {
        $this->detail = $message ?? self::SUMMARY;
        parent::__construct($serviceName, $message === null ? self::SUMMARY : self::SUMMARY . ": {$message}", $previous);
    }

    #[Override]
    public function context(): array
    {
        return [...parent::context(), 'detail' => $this->detail];
    }
}
