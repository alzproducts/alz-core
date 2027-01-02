<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const string REFUNDS = 'shopwired.staff_refunds';

    private const string FAILED = 'shopwired.failed_refunds';

    private const string FIRST_STATE = 'queued';

    private const array STATES = ['queued', 'sending', 'unconfirmed', 'made', 'refused', 'missing'];

    /** States in which ShopWired may be making the refund, so no other refund on the order may be sent. */
    private const array STATES_HOLDING_ORDER = ['sending', 'unconfirmed'];

    private const array STEPS = ['shopwired', 'linnworks', 'status', 'receipt'];

    private const int NO_LOOKS = 0;

    public function up(): void
    {
        $this->createRefunds();
        $this->createFailedRefunds();

        // intentional: the shopwired default privileges grant DML to authenticated; only alz-core writes these tables.
        DB::statement('REVOKE ALL ON ' . self::REFUNDS . ', ' . self::FAILED . ' FROM authenticated, anon');
    }

    public function down(): void
    {
        Schema::dropIfExists(self::FAILED);
        Schema::dropIfExists(self::REFUNDS);
    }

    private function createRefunds(): void
    {
        Schema::create(self::REFUNDS, static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->integer('linnworks_refund_id')->unique('staff_refunds_linnworks_refund_id_unique');
            $table->uuid('linnworks_order_id');
            $table->integer('order_external_id')->index('staff_refunds_order_external_id_index');
            $table->integer('order_reference');
            $table->integer('amount_pence');
            $table->text('state')->default(self::FIRST_STATE);
            $table->integer('shopwired_refund_id')->nullable()->unique('staff_refunds_shopwired_refund_id_unique');
            $table->timestampTz('queued_at');
            $table->timestampTz('sending_at')->nullable();
            $table->smallInteger('looks')->default(self::NO_LOOKS);
            $table->timestampTz('next_look_at')->nullable();
            $table->timestampTz('linnworks_actioned_at')->nullable();
            $table->timestampTz('status_set_at')->nullable();
            $table->timestampTz('receipt_created_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE ' . self::REFUNDS . ' ADD CONSTRAINT staff_refunds_amount_positive CHECK (amount_pence > 0)');
        DB::statement('ALTER TABLE ' . self::REFUNDS . ' ADD CONSTRAINT staff_refunds_state_known CHECK (state IN (' . self::quoted(self::STATES) . '))');
        DB::statement('CREATE UNIQUE INDEX staff_refunds_one_sending_per_order ON ' . self::REFUNDS
            . ' (order_external_id) WHERE state IN (' . self::quoted(self::STATES_HOLDING_ORDER) . ')');
        DB::statement('COMMENT ON TABLE ' . self::REFUNDS . ' IS '
            . "'One row per Linnworks refund that staff started in alz-admin, with how far it got in ShopWired, Linnworks and QuickBooks.'");
    }

    private function createFailedRefunds(): void
    {
        Schema::create(self::FAILED, static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('staff_refund_id')
                ->constrained(self::REFUNDS, indexName: 'failed_refunds_staff_refund_id_foreign')
                ->cascadeOnDelete();
            $table->text('step');
            $table->text('reason');
            $table->timestampTz('created_at');
            $table->unique(['staff_refund_id', 'step'], 'failed_refunds_staff_refund_id_step_unique');
        });

        DB::statement('ALTER TABLE ' . self::FAILED . ' ADD CONSTRAINT failed_refunds_step_known CHECK (step IN (' . self::quoted(self::STEPS) . '))');
        DB::statement('COMMENT ON TABLE ' . self::FAILED . ' IS '
            . "'Refund steps that need staff. A row goes when staff retry the step or it finishes by itself.'");
    }

    /**
     * @param list<string> $values
     */
    private static function quoted(array $values): string
    {
        return "'" . implode("', '", $values) . "'";
    }
};
