<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('service_complaints', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_id')->constrained('services');
            $table->uuid('review_id')->nullable();
            $table->text('description');
            $table->string('status', 32)->default('new');
            $table->foreignUuid('assigned_to')->constrained('users');
            $table->foreignUuid('created_by')->constrained('users');
            $table->text('resolution')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
        Schema::create('service_complaint_history', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('complaint_id')->constrained('service_complaints');
            $table->foreignUuid('actor_id')->constrained('users');
            $table->string('status', 32);
            $table->foreignUuid('assigned_to')->constrained('users');
            $table->text('note')->nullable();
            $table->timestamps();
        });
        Schema::create('service_warranty_claims', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_id')->unique()->constrained('services');
            $table->foreignUuid('previous_service_id')->constrained('services');
            $table->timestamp('previous_finished_at');
            $table->timestamp('warranty_end_at');
            $table->string('status', 32)->default('pending');
            $table->text('note')->nullable();
            $table->text('parts_warranty_note')->nullable();
            $table->boolean('same_issue_confirmed')->default(false);
            $table->foreignUuid('created_by')->constrained('users');
            $table->foreignUuid('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
        Schema::create('service_warranty_claim_history', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('claim_id')->constrained('service_warranty_claims');
            $table->foreignUuid('actor_id')->constrained('users');
            $table->string('status', 32);
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_warranty_claim_history');
        Schema::dropIfExists('service_warranty_claims');
        Schema::dropIfExists('service_complaint_history');
        Schema::dropIfExists('service_complaints');
    }
};
