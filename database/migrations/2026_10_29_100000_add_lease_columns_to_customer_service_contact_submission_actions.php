<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('customer_service.contact_submission_actions', static function (Blueprint $table): void {
            $table->timestampTz('next_attempt_at')->nullable();
            $table->uuid('claim_token')->nullable();
            $table->decimal('quote_value_net', 14, 6)->nullable();
            $table->timestampTz('quote_converted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customer_service.contact_submission_actions', static function (Blueprint $table): void {
            $table->dropColumn(['next_attempt_at', 'claim_token', 'quote_value_net', 'quote_converted_at']);
        });
    }
};
