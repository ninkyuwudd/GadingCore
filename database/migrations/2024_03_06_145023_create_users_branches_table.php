<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateUsersBranchesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('users_branches', function (Blueprint $table) {
            $table->id();
            $table->uuid('user_id');
            $table->uuid('branch_id');
            $table->timestamps();

            $table->foreign('branch_id', 'fk_users_branches_branches1')->references('id')->on('branches');
            $table->foreign('user_id', 'fk_users_branches_users1')->references('id')->on('users');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('users_branches');
    }
}
