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
        Schema::table('service_lists', function (Blueprint $table) {
            $table->decimal('cost', 16, 2)->nullable()->change();
            $table->decimal('amount', 16, 2)->default(0)->change();
            $table->decimal('total_cost', 16, 2)->default(0)->change();
            $table->text('note')->nullable()->change();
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
