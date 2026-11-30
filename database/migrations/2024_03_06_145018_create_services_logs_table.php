<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateServicesLogsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('service_logs', function (Blueprint $table) {
            $table->uuid('id')->default(\Illuminate\Support\Facades\DB::raw('gen_random_uuid()'));
            $table->integer('service_status')->default(100);
            $table->dateTime('timestamp')->nullable();
            $table->uuid('service_id');
            $table->uuid('user_id');
            $table->timestamps();

            $table->primary(['id', 'service_id', 'user_id']);
            $table->foreign('service_id', 'fk_service_logs_services1')->references('id')->on('services');
            $table->foreign('user_id', 'fk_service_logs_users1')->references('id')->on('users');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('service_logs');
    }
}
