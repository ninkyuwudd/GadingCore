<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateServiceDetailsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('service_details', function (Blueprint $table) {
            $table->uuid('id')->default(\Illuminate\Support\Facades\DB::raw('gen_random_uuid()'));
            $table->uuid('service_id');
            $table->dateTimeTz('assign_datetime')->nullable();
            $table->dateTimeTz('tech_departure_datetime')->nullable();
            $table->dateTimeTz('tech_arrive_datetime')->nullable();
            $table->dateTimeTz('start_datetime')->nullable();
            $table->dateTimeTz('finish_datetime')->nullable();
            $table->dateTimeTz('cust_finish_approval_datetime')->nullable();
            $table->text('problem')->nullable();
            $table->text('feedback')->nullable();
            $table->timestamps();

            $table->primary(['id', 'service_id']);
            $table->foreign('service_id', 'fk_service_details_services1')->references('id')->on('services');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('service_details');
    }
}
