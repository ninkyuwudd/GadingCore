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
        Schema::table('user_profiles', function (Blueprint $table) {
            if (Schema::hasColumn('user_profiles', 'address_city_id')) {
                $table->dropForeign('fk_user_profiles_cities1');
            }
        });
        Schema::table('user_profiles', function (Blueprint $table) {
            $table->dropColumn('adress_city');
            $table->dropColumn('adress_district');
            $table->dropColumn('adress_sub_district');
            $table->dropColumn('adress_province');
            $table->dropColumn('adress_postal_code');

            $table->string('address_detail', 128)->nullable();
            $table->string('address_province', 64)->nullable();
            $table->string('address_city', 64)->nullable();
            $table->string('address_district', 64)->nullable();
            $table->string('address_village', 64)->nullable();
            $table->string('address_postal_code', 8)->nullable();

            // The city identifier is already a string, matching cities.id.
            $table->integer('address_province_id')->nullable();
            $table->integer('address_district_id')->nullable();
            $table->bigInteger('address_village_id')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('user_profiles', function (Blueprint $table) {
            $table->dropColumn('address_detail');
            $table->dropColumn('address_province');
            $table->dropColumn('address_city');
            $table->dropColumn('address_district');
            $table->dropColumn('address_village');
            $table->dropColumn('address_postal_code');

            $table->string('adress_detail', 128)->nullable();
            $table->string('adress_city', 64)->nullable();
            $table->string('adress_district', 64)->nullable();
            $table->string('adress_sub_district', 64)->nullable();
            $table->string('adress_province', 64)->nullable();
            $table->string('adress_postal_code', 8)->nullable();

            // The city identifier is already a string, matching cities.id.
            $table->integer('address_province_id')->nullable();
            $table->integer('address_district_id')->nullable();
            $table->integer('address_village_id')->nullable();
        });
    }
};
