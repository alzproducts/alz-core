<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('shopwired.customers', static function (Blueprint $table): void {
            $table->dropUnique('shopwired_customers_email_unique');
            $table->index('email', 'shopwired_customers_email_index');
        });
    }

    public function down(): void
    {
        Schema::table('shopwired.customers', static function (Blueprint $table): void {
            $table->dropIndex('shopwired_customers_email_index');
            $table->unique('email', 'shopwired_customers_email_unique');
        });
    }
};
