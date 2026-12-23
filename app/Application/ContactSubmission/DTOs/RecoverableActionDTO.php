<?php

declare(strict_types=1);

namespace App\Application\ContactSubmission\DTOs;

use App\Application\Contracts\RecoverableActionInterface;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\ContactSubmission\Enums\ActionType;
use App\Domain\Shared\Money\ValueObjects\Money;
use DateTimeImmutable;
use Override;

final readonly class RecoverableActionDTO implements RecoverableActionInterface
{
    public function __construct(
        public string $actionId,
        public string $submissionId,
        public ActionType $actionType,
        public ?AdPlatform $adPlatform,
        public ?Money $quoteValue,
        public ?DateTimeImmutable $quoteConvertedAt,
    ) {}

    /**
     * @return array{action_id: string, submission_id: string, action_type: string, ad_platform: string|null}
     */
    #[Override]
    public function logContext(): array
    {
        return [
            'action_id' => $this->actionId,
            'submission_id' => $this->submissionId,
            'action_type' => $this->actionType->value,
            'ad_platform' => $this->adPlatform?->value,
        ];
    }
}
