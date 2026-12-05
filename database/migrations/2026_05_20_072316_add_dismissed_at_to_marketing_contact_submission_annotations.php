<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement('ALTER TABLE marketing.contact_submission_annotations ADD COLUMN dismissed_at TIMESTAMPTZ NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE marketing.contact_submission_annotations DROP COLUMN dismissed_at');
    }
};
