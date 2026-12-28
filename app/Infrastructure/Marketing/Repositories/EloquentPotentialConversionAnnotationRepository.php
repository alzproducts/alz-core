<?php

declare(strict_types=1);

namespace App\Infrastructure\Marketing\Repositories;

use App\Application\Contracts\Conversion\PotentialConversion\PotentialConversionAnnotationRepositoryInterface;
use App\Application\Conversion\PotentialConversion\Commands\UpsertAnnotationCommand;
use App\Domain\ContactSubmission\Enums\ContactSubmissionAnnotationField;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Conversion\CallTracking\CallAttributionWindowSql;
use App\Infrastructure\Database\DatabaseGateway;
use App\Infrastructure\Marketing\Models\PotentialConversionAnnotationModel;
use App\Infrastructure\Persistence\EloquentGateway;
use Override;

final readonly class EloquentPotentialConversionAnnotationRepository implements PotentialConversionAnnotationRepositoryInterface
{
    public function __construct(
        private EloquentGateway $eloquentGateway,
        private DatabaseGateway $databaseGateway,
        private int $attributionWindowHours,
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
        $this->databaseGateway->runSql(
            self::dismissSql(),
            [$sourceId, $sourceId, $this->attributionWindowHours, $sourceId, $this->attributionWindowHours],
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
    public function claimForSending(string $sourceId, bool $isPotentialQuote): bool
    {
        return $this->databaseGateway->runSql(self::claimForSendingSql(), [$sourceId, $isPotentialQuote]) > 0;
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
        return $this->databaseGateway->runSql(self::noQuoteExpectedSql(), [$sourceId, $sourceId]) > 0;
    }

    private static function dismissSql(): string
    {
        $newRowHasNoLead = self::noLeadActionFor('?');
        $existingRowHasNoLead = self::noLeadActionFor('marketing.potential_conversion_annotations.source_id');

        return <<<SQL
            INSERT INTO marketing.potential_conversion_annotations
                (source_id, dismissed_at, created_at, updated_at)
            SELECT ?, NOW(), NOW(), NOW()
            WHERE {$newRowHasNoLead}
            ON CONFLICT (source_id) DO UPDATE
            SET dismissed_at = NOW(), updated_at = NOW()
            WHERE marketing.potential_conversion_annotations.dismissed_at IS NULL
              AND {$existingRowHasNoLead}
            SQL;
    }

    private static function noLeadActionFor(string $sourceIdExpr): string
    {
        $callFallsInVisitWindow = CallAttributionWindowSql::callFallsInVisitWindow('ctc', 'ctv');

        return <<<SQL
            NOT EXISTS (
                SELECT 1 FROM customer_service.contact_submission_actions
                WHERE contact_submission_id = {$sourceIdExpr}
                  AND action_type = 'lead_received'
            )
            AND NOT EXISTS (
                SELECT 1 FROM customer_service.call_tracking_actions cta
                INNER JOIN customer_service.call_tracking_visits ctv ON ctv.id = cta.call_tracking_visit_id
                INNER JOIN customer_service.call_tracking_calls ctc
                    ON ctc.tracking_number_dialled = ctv.tracking_number_shown
                   AND {$callFallsInVisitWindow}
                WHERE ctc.id = {$sourceIdExpr}
            )
            SQL;
    }

    private static function claimForSendingSql(): string
    {
        return <<<'SQL'
            INSERT INTO marketing.potential_conversion_annotations AS a
                (source_id, is_potential_quote, created_at, updated_at)
            VALUES (?, ?, NOW(), NOW())
            ON CONFLICT (source_id) DO UPDATE
            SET is_potential_quote = EXCLUDED.is_potential_quote, updated_at = NOW()
            WHERE a.dismissed_at IS NULL
            SQL;
    }

    private static function noQuoteExpectedSql(): string
    {
        return <<<'SQL'
            INSERT INTO marketing.potential_conversion_annotations AS a
                (source_id, is_potential_quote, created_at, updated_at)
            SELECT ?, false, NOW(), NOW()
            WHERE NOT EXISTS (
                SELECT 1 FROM customer_service.contact_submission_actions
                WHERE contact_submission_id = ?
                  AND action_type = 'quote_issued'
            )
            ON CONFLICT (source_id) DO UPDATE
            SET is_potential_quote = false, updated_at = NOW()
            WHERE a.is_potential_quote IS NOT FALSE
            SQL;
    }
}
