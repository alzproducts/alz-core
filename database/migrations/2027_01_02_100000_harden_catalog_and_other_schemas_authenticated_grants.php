<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * alz-admin reads only the public, access and config schemas through Supabase, and gets the data of these schemas
 * from the alz-core API, which connects with its own role.
 */
return new class extends Migration {
    private const string ROLE = 'authenticated';

    private const array SCHEMAS = [
        'catalog',
        'checkout',
        'customer_service',
        'linnworks',
        'marketing',
        'operations',
        'public_ingest',
        'reviews_io',
        'shopwired',
    ];

    public function up(): void
    {
        $role = self::ROLE;

        foreach (self::SCHEMAS as $schema) {
            DB::statement("REVOKE ALL ON ALL TABLES IN SCHEMA {$schema} FROM {$role}");
            DB::statement("REVOKE ALL ON ALL SEQUENCES IN SCHEMA {$schema} FROM {$role}");
            DB::statement("REVOKE ALL ON ALL FUNCTIONS IN SCHEMA {$schema} FROM {$role}");
            DB::statement("REVOKE ALL ON SCHEMA {$schema} FROM {$role}");
            DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA {$schema} REVOKE ALL ON TABLES FROM {$role}");
            DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA {$schema} REVOKE ALL ON SEQUENCES FROM {$role}");
        }
    }

    public function down(): void
    {
        throw new LogicException('forward-only');
    }
};
