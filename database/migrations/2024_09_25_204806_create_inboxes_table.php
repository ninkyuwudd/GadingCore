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
        Schema::create('inboxes', function (Blueprint $table) {
            $table->uuid('id')->default(\Illuminate\Support\Facades\DB::raw('gen_random_uuid()'))->primary();
            $table->foreignUuid('user_id')->references('id')->on('users');
            $table->foreignUuid('from_user_id')->references('id')->on('users');
            $table->string('type');
            $table->boolean('is_read')->default(false);
            $table->string('title');
            $table->string('body')->nullable();
            $table->text('data')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inboxs');
    }
};
