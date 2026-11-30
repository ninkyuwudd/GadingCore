<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateServiceListsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('service_lists', function (Blueprint $table) {
            $table->uuid('id')->default(\Illuminate\Support\Facades\DB::raw('gen_random_uuid()'));
            $table->uuid('service_id');
            $table->string('sparepart_name', 64)->nullable();
            $table->float('cost')->nullable();
            $table->string('note', 128)->nullable();
            $table->timestamps();

            $table->primary(['id', 'service_id']);
            $table->foreign('service_id', 'fk_service_lists_services1')->references('id')->on('services');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('service_lists');
    }
}
