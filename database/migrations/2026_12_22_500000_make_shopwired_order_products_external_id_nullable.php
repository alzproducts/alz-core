<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement('ALTER TABLE shopwired.order_products ALTER COLUMN external_id DROP NOT NULL');
    }

    /** intentional: irreversible. Stored lines with no product ID block restoring NOT NULL. */
    public function down(): void
    {
        throw new RuntimeException('Irreversible: stored order lines with no product ID cannot be rolled back.');
    }
};
