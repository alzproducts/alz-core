<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement('ALTER TABLE shopwired.products ALTER COLUMN vat_relief DROP NOT NULL');

        DB::statement("ALTER TABLE shopwired.products ALTER COLUMN category_ids SET DEFAULT '[]'");
        DB::statement("ALTER TABLE shopwired.products ALTER COLUMN images SET DEFAULT '[]'");
        DB::statement("ALTER TABLE shopwired.products ALTER COLUMN custom_fields SET DEFAULT '{}'");
    }

    public function down(): void
    {
        DB::statement('UPDATE shopwired.products SET vat_relief = false WHERE vat_relief IS NULL');
        DB::statement('ALTER TABLE shopwired.products ALTER COLUMN vat_relief SET NOT NULL');

        DB::statement('ALTER TABLE shopwired.products ALTER COLUMN category_ids DROP DEFAULT');
        DB::statement('ALTER TABLE shopwired.products ALTER COLUMN images DROP DEFAULT');
        DB::statement('ALTER TABLE shopwired.products ALTER COLUMN custom_fields DROP DEFAULT');
    }
};
