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
        Schema::table('cities', function (Blueprint $table) {
            $table->decimal('latitude', $precision = 10, $scale = 8)->change();
            $table->decimal('longitude', $precision = 11, $scale = 8)->change();
        });
        Schema::table('user_customers', function (Blueprint $table) {
            $table->decimal('geo_latitude', $precision = 10, $scale = 8)->change();
            $table->decimal('geo_longitude', $precision = 11, $scale = 8)->change();
        });
        Schema::table('user_technicians', function (Blueprint $table) {
            $table->decimal('geo_latitude', $precision = 10, $scale = 8)->change();
            $table->decimal('geo_longitude', $precision = 11, $scale = 8)->change();
        });
        Schema::table('location_tracking_logs', function (Blueprint $table) {
            $table->decimal('geo_latitude', $precision = 10, $scale = 8)->change();
            $table->decimal('geo_longitude', $precision = 11, $scale = 8)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
