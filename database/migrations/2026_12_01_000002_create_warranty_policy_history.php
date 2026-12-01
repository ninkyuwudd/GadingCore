<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('service_warranty_policies', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('days');
            $table->timestamp('effective_from');
            $table->foreignUuid('created_by')->nullable()->constrained('users');
            $table->timestamps();
        });
        DB::table('service_warranty_policies')->insert(['days' => 30, 'effective_from' => '1900-01-01 00:00:00', 'created_at' => now(), 'updated_at' => now()]);
        Schema::table('service_warranty_claims', function (Blueprint $table) { $table->unsignedSmallInteger('warranty_days')->default(30); });
    }

    public function down(): void
    {
        Schema::table('service_warranty_claims', function (Blueprint $table) { $table->dropColumn('warranty_days'); });
        Schema::dropIfExists('service_warranty_policies');
    }
};
