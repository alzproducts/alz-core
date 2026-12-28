<?php

declare(strict_types=1);

namespace App\Infrastructure\ClaimedActions\Models;

use App\Application\ContactSubmission\DTOs\ActionClaimDTO;
use App\Application\Contracts\RecoverableActionInterface;
use App\Domain\ContactSubmission\Enums\ActionStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @template-covariant T of RecoverableActionInterface
 *
 * @property string $id
 * @property ActionStatus $status
 * @property string|null $external_id
 * @property string|null $error_message
 * @property int $attempts
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property CarbonImmutable|null $processing_started_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $next_attempt_at
 * @property string|null $claim_token
 */
abstract class AbstractClaimedActionModel extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    /** @return T */
    abstract public function toRecoverableAction(): RecoverableActionInterface;

    public function toActionClaim(string $claimToken): ActionClaimDTO
    {
        return new ActionClaimDTO(
            token: $claimToken,
            attempts: $this->attempts,
            externalId: $this->external_id,
            createdAt: $this->created_at,
        );
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'status' => ActionStatus::class,
            'attempts' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'processing_started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'next_attempt_at' => 'immutable_datetime',
        ];
    }
}
