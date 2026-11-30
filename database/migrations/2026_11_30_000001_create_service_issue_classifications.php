<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('service_issue_classifications', function (Blueprint $table) {
            $table->foreignUuid('service_id')->primary()->constrained('services');
            $table->string('issue_category', 40)->nullable();
            $table->string('action_category', 40)->nullable();
            $table->foreignUuid('updated_by')->constrained('users');
            $table->timestamps();
        });
        Schema::create('service_classification_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('service_id')->constrained('services');
            $table->foreignUuid('user_id')->constrained('users');
            $table->string('old_issue', 40)->nullable();
            $table->string('new_issue', 40)->nullable();
            $table->string('old_action', 40)->nullable();
            $table->string('new_action', 40)->nullable();
            $table->timestamps();
        });
        Schema::create('service_assignment_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('service_id')->constrained('services');
            $table->foreignUuid('user_id')->constrained('users');
            $table->foreignUuid('previous_technician_id')->nullable()->constrained('users');
            $table->foreignUuid('technician_id')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_assignment_audits');
        Schema::dropIfExists('service_classification_audits');
        Schema::dropIfExists('service_issue_classifications');
    }
};
