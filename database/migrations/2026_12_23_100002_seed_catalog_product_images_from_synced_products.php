<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement(<<<'SQL'
            INSERT INTO catalog.product_images
                (product_external_id, shopwired_image_id, shopwired_url, position, last_associated_at, created_at, updated_at)
            SELECT p.external_id, (image ->> 'id')::bigint, image ->> 'url', (image ->> 'sort_order')::integer, now(), now(), now()
            FROM catalog.products_view p
            CROSS JOIN LATERAL jsonb_array_elements(p.images) AS image
            ON CONFLICT (product_external_id, shopwired_image_id) DO NOTHING
            SQL);
    }

    public function down(): void {}
};
