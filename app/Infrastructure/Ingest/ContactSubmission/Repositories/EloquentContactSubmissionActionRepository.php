<?php

declare(strict_types=1);

namespace App\Infrastructure\Ingest\ContactSubmission\Repositories;

use App\Application\ContactSubmission\DTOs\RecoverableActionDTO;
use App\Application\Contracts\ContactSubmission\ContactSubmissionActionRepositoryInterface;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\ContactSubmission\Enums\ActionStatus;
use App\Domain\ContactSubmission\Enums\ActionType;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Infrastructure\ClaimedActions\Repositories\AbstractClaimedActionRepository;
use App\Infrastructure\Ingest\ContactSubmission\Models\ContactSubmissionActionModel;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Override;

/**
 * @extends AbstractClaimedActionRepository<ContactSubmissionActionModel, RecoverableActionDTO>
 */
final readonly class EloquentContactSubmissionActionRepository extends AbstractClaimedActionRepository implements ContactSubmissionActionRepositoryInterface
{
    private const int QUOTE_VALUE_SCALE = 6;

    #[Override]
    protected function modelClass(): string
    {
        return ContactSubmissionActionModel::class;
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function create(string $submissionId, ActionType $actionType, ?AdPlatform $adPlatform = null): string
    {
        return $this->gateway->insertOne(
            ContactSubmissionActionModel::class,
            [
                'contact_submission_id' => $submissionId,
                'action_type' => $actionType,
                'ad_platform' => $adPlatform,
                'status' => ActionStatus::Pending,
                'attempts' => 0,
            ],
        );
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function createQuoteAction(string $submissionId, AdPlatform $platform, Money $value, DateTimeImmutable $convertedAt): string
    {
        return $this->gateway->insertOne(
            ContactSubmissionActionModel::class,
            [
                'contact_submission_id' => $submissionId,
                'action_type' => ActionType::QuoteIssued,
                'ad_platform' => $platform,
                'status' => ActionStatus::Pending,
                'attempts' => 0,
                'quote_value_net' => $value->formatNet(self::QUOTE_VALUE_SCALE),
                // intentional: the datetime cast drops the offset, so store in the app (UTC) zone
                'quote_converted_at' => CarbonImmutable::instance($convertedAt)->utc(),
            ],
        );
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function findActionType(string $actionId): ?ActionType
    {
        return $this->gateway->query(
            static function () use ($actionId): ?ActionType {
                /** @var ContactSubmissionActionModel|null $model */
                $model = ContactSubmissionActionModel::query()
                    ->where('id', $actionId)
                    ->first(['action_type']);

                return $model?->action_type;
            },
        );
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function getStatus(string $actionId): ?ActionStatus
    {
        return $this->gateway->query(
            static function () use ($actionId): ?ActionStatus {
                /** @var ContactSubmissionActionModel|null $model */
                $model = ContactSubmissionActionModel::query()
                    ->where('id', $actionId)
                    ->first(['status']);

                return $model?->status;
            },
        );
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function hasCompletedAction(string $submissionId, ActionType $actionType): bool
    {
        return $this->gateway->query(
            static fn(): bool => ContactSubmissionActionModel::query()
                ->where('contact_submission_id', $submissionId)
                ->where('action_type', $actionType)
                ->where('status', ActionStatus::Completed)
                ->exists(),
        );
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function findActionStatus(string $submissionId, ActionType $actionType): ?ActionStatus
    {
        return $this->gateway->query(
            static function () use ($submissionId, $actionType): ?ActionStatus {
                $statuses = ContactSubmissionActionModel::query()
                    ->where('contact_submission_id', $submissionId)
                    ->where('action_type', $actionType)
                    ->get(['status'])
                    ->map(static fn(ContactSubmissionActionModel $model): ActionStatus => $model->status);

                return $statuses->sortBy(static fn(ActionStatus $status): int => $status->summaryPrecedence())->first();
            },
        );
    }
}
