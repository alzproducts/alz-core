<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('public_ingest.contact_submissions', static function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));

            $table->string('name', 255);
            $table->string('email', 255);
            $table->string('reason', 50);
            $table->text('message');
            $table->string('phone', 50)->nullable();
            $table->string('customer_type', 50)->nullable();
            $table->string('order_number', 20)->nullable();
            $table->string('delivery_postcode', 20)->nullable();
            $table->smallInteger('quantity')->nullable();

            $table->jsonb('product')->nullable();

            $table->string('shopwired_customer_id', 50)->nullable();

            $table->boolean('consent_marketing')->default(false);
            $table->boolean('consent_statistics')->default(false);
            $table->boolean('consent_preferences')->default(false);
            $table->boolean('consent_has_responded')->default(false);

            $table->string('gclid', 255)->nullable();
            $table->string('utm_source', 255)->nullable();
            $table->string('utm_medium', 255)->nullable();
            $table->string('utm_campaign', 255)->nullable();
            $table->string('utm_content', 255)->nullable();
            $table->string('utm_term', 255)->nullable();

            $table->text('page_url')->nullable();
            $table->text('referrer_url')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestampTz('client_timestamp');
            $table->ipAddress('ip_address');

            $table->timestampTz('created_at')->useCurrent();
        });

        DB::statement("COMMENT ON COLUMN public_ingest.contact_submissions.ip_address IS 'Internal: captured for rate limiting and fraud detection'");
        DB::statement("COMMENT ON COLUMN public_ingest.contact_submissions.gclid IS 'Internal: Google Ads click ID for conversion attribution'");
        DB::statement("COMMENT ON COLUMN public_ingest.contact_submissions.consent_marketing IS 'Consent status at submission time for compliance audit'");

        DB::statement('CREATE INDEX idx_contact_submissions_email ON public_ingest.contact_submissions(email)');
        DB::statement('CREATE INDEX idx_contact_submissions_reason ON public_ingest.contact_submissions(reason)');
        DB::statement('CREATE INDEX idx_contact_submissions_created_at ON public_ingest.contact_submissions(created_at)');
        DB::statement('CREATE INDEX idx_contact_submissions_gclid ON public_ingest.contact_submissions(gclid) WHERE gclid IS NOT NULL');
        DB::statement('CREATE INDEX idx_contact_submissions_order_number ON public_ingest.contact_submissions(order_number) WHERE order_number IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('public_ingest.contact_submissions');
    }
};
