<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateServicePhotosTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('service_photos', function (Blueprint $table) {
            $table->uuid('id')->default(\Illuminate\Support\Facades\DB::raw('gen_random_uuid()'));
            $table->uuid('service_id');
            $table->string('file_url', 128)->nullable();
            $table->string('caption', 128)->nullable();
            $table->timestamps();

            $table->primary(['id', 'service_id']);
            $table->foreign('service_id', 'fk_service_photos_services1')->references('id')->on('services');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('service_photos');
    }
}
