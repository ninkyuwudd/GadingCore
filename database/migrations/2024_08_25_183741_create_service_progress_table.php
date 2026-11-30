<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('service_progress', function (Blueprint $table) {
            $table->uuid('id')->default(\Illuminate\Support\Facades\DB::raw('gen_random_uuid()'))->primary();
            $table->uuid('service_id');
            $table->integer('service_status')->default(0);
            $table->text('reason')->nullable();
            $table->dateTimeTz('datetime')->nullable();
            $table->uuid('user_id')->nullable();

            $table->foreign('service_id', 'fk_service_progress_services1')->references('id')->on('services');
            $table->foreign('user_id', 'fk_service_progress_users1')->references('id')->on('users');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_progress');
    }
};
