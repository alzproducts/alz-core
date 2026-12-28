<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const string ORDERS = 'shopwired.orders';

    private const string COLUMN = 'customer_key';

    private const int SHA256_HEX_LENGTH = 64;

    public function up(): void
    {
        Schema::table(self::ORDERS, static function (Blueprint $table): void {
            $table->char(self::COLUMN, self::SHA256_HEX_LENGTH)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table(self::ORDERS, static function (Blueprint $table): void {
            $table->dropColumn(self::COLUMN);
        });
    }
};
