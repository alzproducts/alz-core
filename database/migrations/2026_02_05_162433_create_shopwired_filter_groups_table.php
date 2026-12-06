<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('shopwired.filter_groups', static function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));

            $table->integer('external_id')->unique();

            $table->string('title', 255);
            $table->integer('option_no')->unique();
            $table->smallInteger('sort_order');

            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->index('option_no');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shopwired.filter_groups');
    }
};
