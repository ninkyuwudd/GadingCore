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
        Schema::table('mst_machines', function (Blueprint $table) {
            $table->dropUnique(['barcode_code']);
            $table->dropColumn('barcode_code');
            $table->dropColumn('type');

            $table->string('code');
            $table->string('name')->change();
            $table->text('photo_img')->nullable()->change();
            $table->text('barcode_img')->nullable()->change();
            $table->foreignUuid('machine_category_id')->references('id')->on('machine_categories');
            $table->boolean('is_active')->default(true);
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
