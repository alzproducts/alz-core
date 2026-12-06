<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('operations.sku_changes', static function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));

            $table->string('old_sku', 255);
            $table->string('new_sku', 255);

            $table->string('reason', 50);

            $table->text('error_message')->nullable();

            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('completed_at')->nullable();
        });

        DB::statement("
            ALTER TABLE operations.sku_changes
            ADD CONSTRAINT sku_changes_reason_check
            CHECK (reason IN ('shorten_long_sku', 'fix_sku_mismatch', 'standardize_format', 'merge_products', 'other'))
        ");

        DB::statement('
            CREATE INDEX idx_sku_changes_incomplete
            ON operations.sku_changes (created_at)
            WHERE completed_at IS NULL
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('operations.sku_changes');
    }
};
