<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const string TABLE = 'operations.sku_changes';

    private const string STATUS_CHECK = 'sku_changes_status_check';

    private const string COMPLETED_CHECK = 'sku_changes_completed_check';

    private const string COMPLETED = 'completed';

    /** Rows written before statuses existed, or by the previous release while this one deploys. */
    private const string STATUS_NOT_RECORDED = 'unknown';

    private const array STATUSES = [
        'started',
        'linnworks_renamed',
        self::COMPLETED,
        'failed',
        'undone',
        'undo_failed',
        'unconfirmed',
        'stuck',
        self::STATUS_NOT_RECORDED,
    ];

    /** What a completed rename looks like, both for older rows and as a rule for new ones. */
    private const string COMPLETED_CLEANLY = 'completed_at IS NOT NULL AND error_message IS NULL';

    public function up(): void
    {
        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->string('status', 30)->default(self::STATUS_NOT_RECORDED);
        });

        DB::statement(sprintf("UPDATE %s SET status = '%s' WHERE %s", self::TABLE, self::COMPLETED, self::COMPLETED_CLEANLY));

        DB::statement(sprintf(
            "ALTER TABLE %s ADD CONSTRAINT %s CHECK (status IN ('%s'))",
            self::TABLE,
            self::STATUS_CHECK,
            implode("', '", self::STATUSES),
        ));

        DB::statement(sprintf(
            "ALTER TABLE %s ADD CONSTRAINT %s CHECK (status <> '%s' OR (%s))",
            self::TABLE,
            self::COMPLETED_CHECK,
            self::COMPLETED,
            self::COMPLETED_CLEANLY,
        ));
    }

    public function down(): void
    {
        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->dropColumn('status');
        });
    }
};
