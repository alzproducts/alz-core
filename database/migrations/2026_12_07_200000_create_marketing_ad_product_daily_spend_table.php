<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('marketing.ad_product_daily_spend', static function (Blueprint $table): void {
            $table->id();
            $table->string('platform', 16);
            $table->date('date');
            $table->bigInteger('campaign_id');
            $table->text('product_item_id');
            $table->decimal('cost', 14, 6);
            $table->bigInteger('clicks');
            $table->bigInteger('impressions');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['platform', 'date', 'campaign_id', 'product_item_id'], 'ad_product_daily_spend_row_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing.ad_product_daily_spend');
    }
};
