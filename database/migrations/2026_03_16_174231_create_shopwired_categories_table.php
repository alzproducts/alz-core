<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('shopwired.categories', static function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));

            $table->integer('external_id')->unique();

            $table->timestampTz('shopwired_created_at');

            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->text('description2')->nullable();
            $table->string('slug', 255);
            $table->string('url', 500);
            $table->boolean('active');
            $table->boolean('featured');
            $table->boolean('trade_only');
            $table->smallInteger('sort_order');

            $table->string('meta_title', 255)->nullable();
            $table->text('meta_description')->nullable();
            $table->string('meta_keywords', 500)->nullable();
            $table->boolean('meta_no_index');

            $table->string('image_url', 500)->nullable();

            $table->jsonb('parent_ids')->default('[]');

            $table->jsonb('custom_fields')->default('{}');

            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shopwired.categories');
    }
};
