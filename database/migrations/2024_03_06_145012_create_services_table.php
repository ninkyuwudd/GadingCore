<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateServicesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('services', function (Blueprint $table) {
            $table->uuid('id')->default(\Illuminate\Support\Facades\DB::raw('gen_random_uuid()'))->primary();
            $table->string('booking_code', 32)->unique('booking_code_UNIQUE');
            $table->integer('status')->default(0);
            $table->uuid('approved_by')->nullable();
            $table->uuid('assigned_by')->nullable();
            $table->float('service_cost')->default(0);
            $table->float('total_cost')->default(0);
            $table->dateTimeTz('booking_datetime')->nullable();
            $table->dateTimeTz('due_date')->nullable();
            $table->float('rating')->nullable();
            $table->uuid('user_technician_id')->nullable();
            $table->uuid('user_admin_id')->nullable();
            $table->timestamps();

            $table->foreign('user_admin_id', 'fk_services_user_admins1')->references('user_id')->on('user_admins');
            $table->foreign('user_technician_id', 'fk_services_user_technicians1')->references('user_id')->on('user_technicians');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('services');
    }
}
