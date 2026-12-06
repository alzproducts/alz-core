<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement('ALTER TABLE shopwired.order_refunds ALTER COLUMN name TYPE TEXT');
    }

    public function down(): void
    {
        DB::statement('UPDATE shopwired.order_refunds SET name = LEFT(name, 255) WHERE LENGTH(name) > 255');
        DB::statement('ALTER TABLE shopwired.order_refunds ALTER COLUMN name TYPE VARCHAR(255)');
    }
};
