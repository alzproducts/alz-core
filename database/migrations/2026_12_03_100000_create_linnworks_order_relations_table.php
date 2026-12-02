<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // intentional: no foreign key to linnworks.orders — a relation can name an order the order sync has not stored.
        Schema::create('linnworks.order_relations', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('linnworks_relation_id')->unique();
            $table->uuid('parent_linnworks_order_id')->index();
            $table->uuid('child_linnworks_order_id')->index();
            $table->string('link_type');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('linnworks.order_relations');
    }
};
