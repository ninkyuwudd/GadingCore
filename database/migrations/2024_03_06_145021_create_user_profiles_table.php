<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateUserProfilesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('user_profiles', function (Blueprint $table) {
            $table->uuid('user_id')->primary();
            $table->string('full_name', 128)->nullable();
            $table->string('image_path', 128)->nullable();
            $table->string('adress_detail', 128)->nullable();
            $table->string('adress_city', 64)->nullable();
            $table->string('adress_district', 64)->nullable();
            $table->string('adress_sub_district', 64)->nullable();
            $table->string('adress_province', 64)->nullable();
            $table->string('adress_postal_code', 8)->nullable();
            $table->string('address_city_id', 5)->nullable();

            $table->timestamps();

            $table->foreign('user_id', 'fk_user_profiles_users1')->references('id')->on('users');
            $table->foreign('address_city_id', 'fk_user_profiles_cities1')->references('id')->on('cities');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('user_profiles');
    }
}
