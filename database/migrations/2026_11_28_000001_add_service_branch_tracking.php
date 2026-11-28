<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->foreignUuid('branch_id')->nullable()->constrained('branches');
        });
        Schema::create('service_branch_history', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('service_id')->constrained('services');
            $table->foreignUuid('from_branch_id')->nullable()->constrained('branches');
            $table->foreignUuid('to_branch_id')->constrained('branches');
            $table->foreignUuid('user_id')->constrained('users');
            $table->text('reason')->nullable();
            $table->timestamps();
        });
        Schema::create('service_export_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id')->constrained('users');
            $table->string('report');
            $table->text('filters');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_export_audits');
        Schema::dropIfExists('service_branch_history');
        Schema::table('services', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
        });
    }
};
