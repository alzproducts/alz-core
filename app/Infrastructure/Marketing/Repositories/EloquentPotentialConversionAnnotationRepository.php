<?php

declare(strict_types=1);

namespace App\Infrastructure\Marketing\Repositories;

use App\Application\Contracts\Conversion\PotentialConversion\PotentialConversionAnnotationRepositoryInterface;
use App\Application\Conversion\PotentialConversion\Commands\UpsertAnnotationCommand;
use App\Domain\ContactSubmission\Enums\ContactSubmissionAnnotationField;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Database\DatabaseGateway;
use App\Infrastructure\Marketing\Models\PotentialConversionAnnotationModel;
use App\Infrastructure\Persistence\EloquentGateway;
use Override;

final readonly class EloquentPotentialConversionAnnotationRepository implements PotentialConversionAnnotationRepositoryInterface
{
    public function __construct(
        private EloquentGateway $eloquentGateway,
        private DatabaseGateway $databaseGateway,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function upsert(UpsertAnnotationCommand $command): void
    {
        $this->eloquentGateway->upsertOne(
            modelClass: PotentialConversionAnnotationModel::class,
            attributes: [
                'source_id' => $command->sourceId,
                ...$command->valuesToSet,
                ...\array_fill_keys(
                    \array_map(
                        static fn(ContactSubmissionAnnotationField $c): string => $c->value,
                        $command->columnsToClear,
                    ),
                    null,
                ),
            ],
            uniqueBy: ['source_id'],
        );
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function markDismissed(string $sourceId): void
    {
        $this->databaseGateway->runSql(self::dismissSql(), [$sourceId, $sourceId, $sourceId]);
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function markNoQuoteExpected(string $sourceId): bool
    {
        return $this->databaseGateway->runSql(self::noQuoteExpectedSql(), [$sourceId]) > 0;
    }

    private static function dismissSql(): string
    {
        $insertGuards = self::noLeadGuardPair('?');
        $updateGuards = self::noLeadGuardPair('marketing.potential_conversion_annotations.source_id');

        return <<<SQL
            INSERT INTO marketing.potential_conversion_annotations
                (source_id, dismissed_at, created_at, updated_at)
            SELECT ?, NOW(), NOW(), NOW()
            WHERE {$insertGuards}
            ON CONFLICT (source_id) DO UPDATE
            SET dismissed_at = NOW(), updated_at = NOW()
            WHERE marketing.potential_conversion_annotations.dismissed_at IS NULL
              AND {$updateGuards}
            SQL;
    }

    private static function noLeadGuardPair(string $idExpr): string
    {
        return <<<SQL
            NOT EXISTS (
                SELECT 1 FROM customer_service.contact_submission_actions
                WHERE contact_submission_id = {$idExpr}
                  AND action_type = 'lead_received'
            )
            AND NOT EXISTS (
                SELECT 1 FROM customer_service.call_tracking_actions cta
                INNER JOIN customer_service.call_tracking_visits ctv ON ctv.id = cta.call_tracking_visit_id
                INNER JOIN customer_service.call_tracking_calls ctc
                    ON ctc.tracking_number_dialled = ctv.tracking_number_shown
                   AND ctc.created_at >= ctv.created_at
                   AND ctc.created_at < ctv.created_at + INTERVAL '6 hours'
                WHERE ctc.id = {$idExpr}
            )
            SQL;
    }

    private static function noQuoteExpectedSql(): string
    {
        return <<<'SQL'
            UPDATE marketing.potential_conversion_annotations a
            SET is_potential_quote = false, updated_at = NOW()
            WHERE a.source_id = ?
              AND a.is_potential_quote = true
              AND NOT EXISTS (
                  SELECT 1 FROM customer_service.contact_submission_actions
                  WHERE contact_submission_id = a.source_id
                    AND action_type = 'quote_issued'
              )
            SQL;
    }
}
