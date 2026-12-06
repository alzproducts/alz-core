<?php

declare(strict_types=1);

use App\Infrastructure\Shopwired\Models\OrderProductModel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('shopwired.order_products', static function (Blueprint $table): void {
            $table->string('variation_hash', 32)->nullable()->after('variation');
            $table->index(
                ['order_external_id', 'external_id', 'variation_hash'],
                'order_products_oed_eid_vhash_idx',
            );
        });

        OrderProductModel::query()
            ->chunkById(1000, static function ($products): void {
                $caseClauses = [];
                $bindings = [];
                $ids = [];

                foreach ($products as $product) {
                    $hash = OrderProductModel::computeLineItemHash($product);
                    $caseClauses[] = 'WHEN id = ? THEN ?';
                    $bindings[] = $product->id;
                    $bindings[] = $hash;
                    $ids[] = $product->id;
                }

                $caseExpr = implode(' ', $caseClauses);
                $placeholders = implode(',', array_fill(0, count($ids), '?'));

                DB::update(
                    "UPDATE shopwired.order_products
                     SET variation_hash = CASE {$caseExpr} END,
                         updated_at = NOW()
                     WHERE id IN ({$placeholders})",
                    array_merge($bindings, $ids),
                );
            });
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS shopwired."order_products_oed_eid_vhash_idx"');

        Schema::table('shopwired.order_products', static function (Blueprint $table): void {
            $table->dropColumn('variation_hash');
        });
    }
};
