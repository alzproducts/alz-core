<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('catalog.credit_product_popularity_snapshots', static function (Blueprint $table): void {
            $table->date('snapshot_date');
            $table->smallInteger('algorithm_version');
            $table->integer('parent_external_id');

            $table->string('sku')->nullable();
            $table->text('title')->nullable();
            $table->boolean('is_active')->nullable();

            $table->smallInteger('calculated_sort_order');
            $table->integer('current_sort_order')->nullable();

            $table->decimal('main_qty', 12, 0);
            $table->decimal('main_turnover', 14, 2);
            $table->decimal('recent_qty', 12, 0);
            $table->decimal('recent_turnover', 14, 2);

            $table->decimal('main_qty_rank', 5, 2);
            $table->decimal('main_turnover_rank', 5, 2);
            $table->decimal('recent_qty_rank', 5, 2);
            $table->decimal('recent_turnover_rank', 5, 2);

            $table->decimal('main_score', 5, 2);
            $table->decimal('recent_score', 5, 2);
            $table->decimal('final_score', 5, 2);
            $table->decimal('trend', 5, 2);

            $table->string('credit_tier')->nullable();

            $table->timestampsTz();

            $table->primary(['snapshot_date', 'parent_external_id']);

            $table->foreign('algorithm_version')
                ->references('algorithm_version')
                ->on('catalog.credit_product_popularity_ranking_config')
                ->restrictOnDelete();

            $table->index(['parent_external_id', 'snapshot_date'], 'idx_credit_popularity_snapshots_history');

            $table->index(['algorithm_version', 'snapshot_date'], 'idx_credit_popularity_snapshots_by_version');
        });

        DB::statement('
            ALTER TABLE catalog.credit_product_popularity_snapshots
                ALTER COLUMN created_at SET DEFAULT NOW(),
                ALTER COLUMN updated_at SET DEFAULT NOW()
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog.credit_product_popularity_snapshots');
    }
};
