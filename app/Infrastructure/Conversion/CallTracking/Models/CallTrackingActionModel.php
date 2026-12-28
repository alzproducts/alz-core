<?php

declare(strict_types=1);

namespace App\Infrastructure\Conversion\CallTracking\Models;

use App\Application\Conversion\CallTracking\DTOs\RecoverableCallActionDTO;
use App\Application\Conversion\Enums\AdPlatform;
use App\Infrastructure\CallTracking\Models\CallTrackingCallModel;
use App\Infrastructure\ClaimedActions\Models\AbstractClaimedActionModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * @extends AbstractClaimedActionModel<RecoverableCallActionDTO>
 *
 * @property string $call_tracking_visit_id
 * @property string|null $call_tracking_call_id
 * @property AdPlatform $ad_platform
 * @property-read CallTrackingCallModel|null $trackedCall
 */
final class CallTrackingActionModel extends AbstractClaimedActionModel
{
    protected $table = 'customer_service.call_tracking_actions';

    /**
     * @return BelongsTo<CallTrackingCallModel, $this>
     */
    public function trackedCall(): BelongsTo
    {
        return $this->belongsTo(CallTrackingCallModel::class, 'call_tracking_call_id');
    }

    #[Override]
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
            ...parent::casts(),
            'ad_platform' => AdPlatform::class,
        ];
    }
}
