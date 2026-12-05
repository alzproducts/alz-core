<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement('CREATE INDEX idx_ct_calls_created ON customer_service.call_tracking_calls(created_at)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS customer_service.idx_ct_calls_created');
    }
};
