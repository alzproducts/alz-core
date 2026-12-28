<?php

declare(strict_types=1);

namespace App\Infrastructure\Ingest\ContactSubmission\Models;

use App\Application\ContactSubmission\DTOs\RecoverableActionDTO;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\ContactSubmission\Enums\ActionType;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Infrastructure\ClaimedActions\Models\AbstractClaimedActionModel;
use Carbon\CarbonImmutable;
use Override;

/**
 * @extends AbstractClaimedActionModel<RecoverableActionDTO>
 *
 * @property string $contact_submission_id
 * @property ActionType $action_type
 * @property AdPlatform|null $ad_platform
 * @property string|null $quote_value_net
 * @property CarbonImmutable|null $quote_converted_at
 */
final class ContactSubmissionActionModel extends AbstractClaimedActionModel
{
    protected $table = 'customer_service.contact_submission_actions';

    #[Override]
    public function toRecoverableAction(): RecoverableActionDTO
    {
        return new RecoverableActionDTO(
            actionId: $this->id,
            submissionId: $this->contact_submission_id,
            actionType: $this->action_type,
            adPlatform: $this->ad_platform,
            quoteValue: $this->quote_value_net === null ? null : Money::exclusiveFromString($this->quote_value_net),
            quoteConvertedAt: $this->quote_converted_at,
        );
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'action_type' => ActionType::class,
            'ad_platform' => AdPlatform::class,
            'quote_value_net' => 'decimal:6',
            'quote_converted_at' => 'immutable_datetime',
        ];
    }
}
