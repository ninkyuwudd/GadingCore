<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateServiceCancelsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('service_cancels', function (Blueprint $table) {
            $table->uuid('service_id')->primary();
            $table->string('reason', 45)->nullable();
            $table->dateTimeTz('cancel_datetime')->nullable();
            $table->timestamps();

            $table->foreign('service_id', 'fk_service_cancels_services1')->references('id')->on('services');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('service_cancels');
    }
}
