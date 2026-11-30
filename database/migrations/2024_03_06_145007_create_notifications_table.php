<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateNotificationsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->default(\Illuminate\Support\Facades\DB::raw('gen_random_uuid()'))->primary();
            $table->uuid('user_id');
            $table->string('title', 128)->nullable();
            $table->text('message')->nullable();
            $table->boolean('is_read')->nullable();
            $table->dateTime('read_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id', 'fk_notifications_users1')->references('id')->on('users');
            $table->index('user_id', 'fk_notifications_users1_idx');
            $table->index('is_read', 'is_read_idx');
            $table->index('read_at', 'read_at_idx');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('notifications');
    }
}
