<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('shopwired.webhook_events', static function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));

            $table->integer('subject_id');
            $table->string('topic', 50);
            $table->bigInteger('webhook_id')->unique();
            $table->timestampTz('event_time');

            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->index(['subject_id', 'topic', 'webhook_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shopwired.webhook_events');
    }
};
