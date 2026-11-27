<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateUserTechniciansTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('user_technicians', function (Blueprint $table) {
            $table->uuid('user_id')->primary();
            $table->float('avg_rating')->default(0);
            $table->point('geo_longitude')->nullable();
            $table->timestamps();

            $table->foreign('user_id', 'fk_user_technicians_users1')->references('id')->on('users');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('user_technicians');
    }
}
