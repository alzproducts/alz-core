<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const array ORDER_TABLES = ['shopwired.orders', 'linnworks.orders'];

    private const string COLUMN = 'customer_key';

    private const int SHA256_HEX_LENGTH = 64;

    public function up(): void
    {
        foreach (self::ORDER_TABLES as $orders) {
            Schema::table($orders, static function (Blueprint $table): void {
                $table->char(self::COLUMN, self::SHA256_HEX_LENGTH)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::ORDER_TABLES as $orders) {
            Schema::table($orders, static function (Blueprint $table): void {
                $table->dropColumn(self::COLUMN);
            });
        }
    }
};
