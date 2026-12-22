<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const string TABLE = 'customer_service.call_tracking_visits';

    private const string LAST_SHOWN_INDEX = 'idx_ct_visits_last_shown';

    private const string LAST_SHOWN_AT = 'COALESCE(last_seen_at, created_at)';

    public function up(): void
    {
        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->timestampTz('last_seen_at')->nullable();
        });

        DB::statement(sprintf('CREATE INDEX %s ON %s ((%s))', self::LAST_SHOWN_INDEX, self::TABLE, self::LAST_SHOWN_AT));
    }

    public function down(): void
    {
        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->dropColumn('last_seen_at');
        });
    }
};
