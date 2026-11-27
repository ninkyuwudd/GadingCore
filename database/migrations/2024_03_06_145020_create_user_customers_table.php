<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateUserCustomersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('user_customers', function (Blueprint $table) {
            $table->uuid('user_id')->primary();
            $table->float('geo_latitude')->nullable();
            $table->float('geo_longitude')->nullable();
            $table->text('geo_url')->nullable();
            $table->string('company_name', 64)->nullable();
            $table->boolean('is_completed')->nullable()->default(false);
            $table->timestamps();

            $table->foreign('user_id', 'fk_user_customers_users1')->references('id')->on('users');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('user_customers');
    }
}
