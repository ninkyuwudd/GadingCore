<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBranchesCitiesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('branch_city', function (Blueprint $table) {
            $table->id();
            $table->uuid('branch_id');
            $table->string('city_id', 5);
            $table->timestamps();

            $table->foreign('branch_id', 'fk_branch_city_branches1')->references('id')->on('branches');
            $table->foreign('city_id', 'fk_branch_city_cities1')->references('id')->on('cities');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('branch_city');
    }
}
