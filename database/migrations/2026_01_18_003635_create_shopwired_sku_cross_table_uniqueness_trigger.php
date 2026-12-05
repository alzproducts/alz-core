<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement("
            CREATE OR REPLACE FUNCTION utils.check_shopwired_sku_cross_table_uniqueness()
            RETURNS trigger
            LANGUAGE plpgsql
            AS \$\$
            BEGIN
                IF NEW.sku IS NULL THEN
                    RETURN NEW;
                END IF;

                IF TG_TABLE_NAME = 'product_variations' THEN
                    IF EXISTS (SELECT 1 FROM shopwired.products WHERE sku = NEW.sku) THEN
                        RAISE EXCEPTION 'Cross-table SKU conflict: ''%'' already exists in shopwired.products', NEW.sku;
                    END IF;
                ELSIF TG_TABLE_NAME = 'products' THEN
                    IF EXISTS (SELECT 1 FROM shopwired.product_variations WHERE sku = NEW.sku) THEN
                        RAISE EXCEPTION 'Cross-table SKU conflict: ''%'' already exists in shopwired.product_variations', NEW.sku;
                    END IF;
                END IF;

                RETURN NEW;
            END;
            \$\$
        ");

        DB::statement('
            CREATE TRIGGER check_variation_sku_cross_table
            BEFORE INSERT OR UPDATE OF sku ON shopwired.product_variations
            FOR EACH ROW
            EXECUTE FUNCTION utils.check_shopwired_sku_cross_table_uniqueness()
        ');

        DB::statement('
            CREATE TRIGGER check_product_sku_cross_table
            BEFORE INSERT OR UPDATE OF sku ON shopwired.products
            FOR EACH ROW
            EXECUTE FUNCTION utils.check_shopwired_sku_cross_table_uniqueness()
        ');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS check_product_sku_cross_table ON shopwired.products');
        DB::statement('DROP TRIGGER IF EXISTS check_variation_sku_cross_table ON shopwired.product_variations');

        DB::statement('DROP FUNCTION IF EXISTS utils.check_shopwired_sku_cross_table_uniqueness()');
    }
};
