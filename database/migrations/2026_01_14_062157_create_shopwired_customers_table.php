<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('shopwired.customers', static function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));

            $table->integer('external_id')->unique();

            $table->string('email', 255)->unique();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('company_name', 255)->nullable();

            $table->boolean('is_trade')->default(false);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_credit_enabled')->nullable();

            $table->string('phone', 50)->nullable();
            $table->string('mobile_phone', 50)->nullable();
            $table->boolean('accepts_marketing')->default(false);

            $table->string('address_line1', 255)->nullable();
            $table->string('address_line2', 255)->nullable();
            $table->string('address_line3', 255)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('province', 100)->nullable();
            $table->string('postcode', 20)->nullable();

            $table->text('notes')->nullable();

            $table->jsonb('custom_fields')->nullable();

            $table->timestampTz('shopwired_created_at');
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->index('is_trade');
            $table->index('is_active');
            $table->index('shopwired_created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shopwired.customers');
    }
};
