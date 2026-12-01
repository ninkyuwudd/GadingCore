<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('service_sla_policies', function (Blueprint $table) {
            $table->id(); $table->foreignUuid('branch_id')->nullable()->constrained('branches');
            $table->string('timezone', 64); $table->string('work_start', 5); $table->string('work_end', 5);
            $table->unsignedInteger('response_minutes'); $table->unsignedInteger('resolution_minutes');
            $table->timestamp('effective_from'); $table->foreignUuid('created_by')->nullable()->constrained('users'); $table->timestamps();
        });
        DB::table('service_sla_policies')->insert(['timezone' => 'Asia/Jakarta', 'work_start' => '08:00', 'work_end' => '17:00', 'response_minutes' => 240, 'resolution_minutes' => 1620, 'effective_from' => '1900-01-01 00:00:00', 'created_at' => now(), 'updated_at' => now()]);
        Schema::create('service_sla_holidays', function (Blueprint $table) {
            $table->id(); $table->foreignUuid('branch_id')->nullable()->constrained('branches');
            $table->date('date'); $table->string('name', 255); $table->foreignUuid('created_by')->constrained('users'); $table->timestamps();
            $table->timestamp('removed_at')->nullable(); $table->foreignUuid('removed_by')->nullable()->constrained('users');
        });
        Schema::create('service_billing_invoices', function (Blueprint $table) {
            $table->uuid('id')->primary(); $table->foreignUuid('service_id')->constrained('services'); $table->index('service_id');
            $table->foreignUuid('branch_id')->constrained('branches'); $table->bigInteger('service_cents'); $table->bigInteger('parts_cents');
            $table->bigInteger('total_cents'); $table->text('items_snapshot'); $table->timestamp('issued_at');
            $table->foreignUuid('issued_by')->constrained('users'); $table->timestamp('voided_at')->nullable();
            $table->foreignUuid('voided_by')->nullable()->constrained('users'); $table->text('void_reason')->nullable(); $table->timestamps();
        });
        Schema::create('service_billing_receipts', function (Blueprint $table) {
            $table->uuid('id')->primary(); $table->foreignUuid('invoice_id')->constrained('service_billing_invoices');
            $table->bigInteger('amount_cents'); $table->timestamp('paid_at'); $table->string('method', 64); $table->string('reference', 255)->nullable();
            $table->foreignUuid('recorded_by')->constrained('users'); $table->timestamp('voided_at')->nullable();
            $table->foreignUuid('voided_by')->nullable()->constrained('users'); $table->text('void_reason')->nullable(); $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_billing_receipts'); Schema::dropIfExists('service_billing_invoices');
        Schema::dropIfExists('service_sla_holidays'); Schema::dropIfExists('service_sla_policies');
    }
};
