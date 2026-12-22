<?php

declare(strict_types=1);

namespace App\Infrastructure\Conversion\CallTracking\Models;

use App\Application\ContactSubmission\DTOs\ActionClaimDTO;
use App\Application\Conversion\CallTracking\DTOs\RecoverableCallActionDTO;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Conversion\CallTracking\Enums\CallTrackingActionStatus;
use App\Infrastructure\CallTracking\Models\CallTrackingCallModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * @property string $id
 * @property string $call_tracking_visit_id
 * @property string|null $call_tracking_call_id
 * @property AdPlatform $ad_platform
 * @property CallTrackingActionStatus $status
 * @property string|null $external_id
 * @property string|null $error_message
 * @property int $attempts
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property CarbonImmutable|null $processing_started_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $next_attempt_at
 * @property string|null $claim_token
 * @property-read CallTrackingCallModel|null $trackedCall
 */
final class CallTrackingActionModel extends Model
{
    use HasUuids;

    protected $table = 'customer_service.call_tracking_actions';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    /**
     * @return BelongsTo<CallTrackingCallModel, $this>
     */
    public function trackedCall(): BelongsTo
    {
        return $this->belongsTo(CallTrackingCallModel::class, 'call_tracking_call_id');
    }

    public function toActionClaim(string $claimToken): ActionClaimDTO
    {
        return new ActionClaimDTO(
            token: $claimToken,
            attempts: $this->attempts,
            externalId: $this->external_id,
            createdAt: $this->created_at,
        );
    }

    public function toRecoverableAction(): RecoverableCallActionDTO
    {
        return new RecoverableCallActionDTO(
            actionId: $this->id,
            visitId: $this->call_tracking_visit_id,
            platform: $this->ad_platform,
            callerPhone: $this->trackedCall?->caller_phone_number,
        );
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'ad_platform' => AdPlatform::class,
            'status' => CallTrackingActionStatus::class,
            'attempts' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'processing_started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'next_attempt_at' => 'immutable_datetime',
        ];
    }
}
