<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('location_tracking_logs', function (Blueprint $table) {
            $table->uuid('service_id')->nullable()->after('id');
            $table->uuid('user_id')->nullable()->after('service_id');
            $table->integer('service_status')->default(100);

            $table->foreign('service_id')->references('id')->on('services');
            $table->foreign('user_id')->references('id')->on('users');
        });

        Schema::table('services', function (Blueprint $table) {
            $table->uuid('user_customer_id')->nullable();
            $table->uuid('machine_id')->nullable();

            $table->foreign('user_customer_id')->references('id')->on('users');
            $table->foreign('machine_id')->references('id')->on('machines');
        });

        Schema::table('service_details', function (Blueprint $table) {
            $table->string('location', 255)->nullable();
        });

        Schema::table('service_photos', function (Blueprint $table) {
            $table->dropColumn('file_url');
            $table->string('image_path', 255)->nullable()->after('service_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('location_tracking_logs', function (Blueprint $table) {
            $table->dropForeign('location_tracking_logs_user_id_foreign');
            $table->dropForeign('location_tracking_logs_service_id_foreign');
            $table->dropColumn('service_id');
            $table->dropColumn('user_id');
            $table->dropColumn('service_status');
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropForeign('services_machine_id_foreign');
            $table->dropColumn('machine_id');
            $table->dropForeign('services_user_customer_id_foreign');
            $table->dropColumn('user_customer_id');
        });

        Schema::table('service_details', function (Blueprint $table) {
            $table->dropColumn('location');
        });

        Schema::table('service_photos', function (Blueprint $table) {
            $table->string('file_url', 255)->nullable()->after('service_id');
            $table->dropColumn('image_path');
        });
    }
};
