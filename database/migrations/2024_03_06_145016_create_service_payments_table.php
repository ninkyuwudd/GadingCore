<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateServicePaymentsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('service_payments', function (Blueprint $table) {
            $table->uuid('id')->default(\Illuminate\Support\Facades\DB::raw('gen_random_uuid()'));
            $table->uuid('service_id');
            $table->integer('status')->nullable();
            $table->float('total_payment')->nullable();
            $table->float('paid_amount')->nullable();
            $table->string('notes', 128)->nullable();
            $table->string('method', 32)->nullable();
            $table->timestamps();

            $table->primary(['id', 'service_id']);
            $table->foreign('service_id', 'fk_service_payments_services1')->references('id')->on('services');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('service_payments');
    }
}
