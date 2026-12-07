<?php

declare(strict_types=1);

namespace App\Infrastructure\GoogleAds\Exceptions;

use App\Infrastructure\Exceptions\ApiException;
use Override;

final class InvalidGoogleAdsResponseException extends ApiException
{
    public function __construct(
        public readonly string $field,
        public readonly string $detail,
    ) {
        parent::__construct('Invalid Google Ads API response');
    }

    public static function missingField(string $field, string $context = ''): self
    {
        return new self($field, 'missing required field' . ($context !== '' ? " ({$context})" : ''));
    }

    public static function invalidValue(string $field, string $reason): self
    {
        return new self($field, $reason);
    }

    public function summary(): string
    {
        return $this->field === '' ? $this->detail : "{$this->field}: {$this->detail}";
    }

    #[Override]
    public function context(): array
    {
        return ['field' => $this->field, 'detail' => $this->detail];
    }
}
