<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('location_tracking_logs', function (Blueprint $table) {
            $table->dateTime('recorded_at', 6)->nullable()->index();
        });
        DB::table('location_tracking_logs')->whereNull('recorded_at')->update(['recorded_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('location_tracking_logs', function (Blueprint $table) {
            $table->dropColumn('recorded_at');
        });
    }
};
