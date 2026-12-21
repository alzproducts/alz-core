<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const string TABLE = 'customer_service.call_tracking_actions';

    private const string CALL_FOREIGN_KEY = 'fk_ct_actions_call';

    /** Actions that still need their caller's phone number to finish. */
    private const string UNFINISHED_STATUSES = "'pending', 'processing'";

    /** A call belongs to a visit when it dials the visit's number within this time of the visit. */
    private const string ATTRIBUTION_WINDOW = "INTERVAL '6 hours'";

    public function up(): void
    {
        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->uuid('call_tracking_call_id')->nullable();
            $table->foreign('call_tracking_call_id', self::CALL_FOREIGN_KEY)
                ->references('id')
                ->on('customer_service.call_tracking_calls')
                ->nullOnDelete();
            $table->timestampTz('next_attempt_at')->nullable();
            $table->uuid('claim_token')->nullable();
        });

        $this->linkUnfinishedActionsToTheirOnlySubmittedCall();
    }

    public function down(): void
    {
        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->dropForeign(self::CALL_FOREIGN_KEY);
            $table->dropColumn(['call_tracking_call_id', 'next_attempt_at', 'claim_token']);
        });
    }

    /**
     * Submitting a call's lead always sets is_potential_quote on that call's annotation, so a set value marks a
     * submitted call. An action with several candidate calls stays unlinked, because a guess could upload the wrong caller.
     */
    private function linkUnfinishedActionsToTheirOnlySubmittedCall(): void
    {
        DB::statement(sprintf(
            <<<'SQL'
                UPDATE customer_service.call_tracking_actions AS target
                SET call_tracking_call_id = matched.call_id
                FROM (
                    SELECT actions.id AS action_id, (array_agg(calls.id))[1] AS call_id
                    FROM customer_service.call_tracking_actions actions
                    INNER JOIN customer_service.call_tracking_visits visits
                        ON visits.id = actions.call_tracking_visit_id
                    INNER JOIN customer_service.call_tracking_calls calls
                        ON calls.tracking_number_dialled = visits.tracking_number_shown
                       AND calls.created_at >= visits.created_at
                       AND calls.created_at < visits.created_at + %1$s
                    INNER JOIN marketing.potential_conversion_annotations annotations
                        ON annotations.source_id = calls.id
                       AND annotations.is_potential_quote IS NOT NULL
                    WHERE actions.status IN (%2$s)
                    GROUP BY actions.id
                    HAVING COUNT(*) = 1
                ) AS matched
                WHERE target.id = matched.action_id
                SQL,
            self::ATTRIBUTION_WINDOW,
            self::UNFINISHED_STATUSES,
        ));
    }
};
