<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('shopwired.custom_field_definitions', static function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));

            $table->integer('external_id')->unique();

            $table->string('name', 40);
            $table->string('type', 20);
            $table->string('label', 255)->nullable();
            $table->string('item_type', 20);
            $table->integer('sort_order')->nullable();

            $table->jsonb('allowed_values')->nullable();

            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->index('item_type');
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shopwired.custom_field_definitions');
    }
};
