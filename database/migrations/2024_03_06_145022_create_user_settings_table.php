<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateUserSettingsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('user_settings', function (Blueprint $table) {
            $table->id();
            $table->uuid('user_id');
            $table->uuid('settings_id');
            $table->string('values', 45)->nullable();
            $table->timestamps();

            $table->foreign('settings_id', 'fk_user_settings_settings1')->references('id')->on('settings');
            $table->foreign('user_id', 'fk_user_settings_users1')->references('id')->on('users');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('user_settings');
    }
}
