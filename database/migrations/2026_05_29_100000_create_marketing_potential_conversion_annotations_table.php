<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('marketing.potential_conversion_annotations', static function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));

            $table->uuid('source_id');

            $table->boolean('is_potential_quote')->nullable();
            $table->text('notes')->nullable();
            $table->timestampTz('quoted_at')->nullable();
            $table->timestampTz('dismissed_at')->nullable();

            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
        });

        DB::statement('CREATE UNIQUE INDEX idx_pca_source_id ON marketing.potential_conversion_annotations(source_id)');

        DB::statement(<<<'SQL'
            INSERT INTO marketing.potential_conversion_annotations
                (id, source_id, is_potential_quote, notes, quoted_at, dismissed_at, created_at, updated_at)
            SELECT id, contact_submission_id, is_potential_quote, notes, quoted_at, dismissed_at, created_at, updated_at
            FROM marketing.contact_submission_annotations
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing.potential_conversion_annotations');
    }
};
