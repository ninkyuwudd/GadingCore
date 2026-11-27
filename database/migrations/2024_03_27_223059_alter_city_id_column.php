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
        Schema::disableForeignKeyConstraints();

        Schema::table('cities', function (Blueprint $table) {
            $table->string('id', 5)->change();
        });
        Schema::table('branch_city', function (Blueprint $table) {
            $table->dropForeign('fk_branch_city_cities1');
            // $table->string('city_id', 5)->change();
            // $table->foreign('city_id', 'fk_branch_city_cities1')->references('id')->on('cities');
        });
        Schema::table('user_profiles', function (Blueprint $table) {
            $table->string('address_city_id', 5)->change();
        });
        Schema::enableForeignKeyConstraints();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
