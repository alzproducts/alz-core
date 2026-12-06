<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds;

use Microsoft\MsAds\Rest\Model\CampaignManagementService\BatchError;

final readonly class BingAdsPartialErrors
{
    /**
     * @param non-empty-list<BatchError> $errors
     */
    public function __construct(
        private array $errors,
    ) {}

    /**
     * @return array{count: int, codes: list<int|null>, messages: list<string|null>}
     */
    public function logContext(): array
    {
        return [
            'count' => \count($this->errors),
            'codes' => $this->codes(),
            'messages' => \array_map(static fn(BatchError $error): ?string => $error->getMessage(), $this->errors),
        ];
    }

    public function redactedDetail(): string
    {
        $codes = \array_map(static fn(?int $code): string => $code === null ? 'unknown' : (string) $code, $this->codes());

        return \sprintf('Conversion rejected by Bing (codes: %s)', \implode(', ', $codes));
    }

    /**
     * @return list<int|null>
     */
    private function codes(): array
    {
        return \array_map(static fn(BatchError $error): ?int => $error->getCode(), $this->errors);
    }
}
