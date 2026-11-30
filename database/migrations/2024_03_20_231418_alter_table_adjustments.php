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
        Schema::table('user_technicians', function (Blueprint $table) {
            $table->dropColumn('geo_longitude');
        });

        Schema::table('service_photos', function (Blueprint $table) {
            $table->integer('service_status')->default(0)->after('service_id');
        });

        Schema::table('user_technicians', function (Blueprint $table) {
            $table->float('geo_longitude')->nullable()->after('avg_rating');
            $table->float('geo_latitude')->nullable()->after('geo_longitude');
        });

        Schema::table('service_lists', function (Blueprint $table) {
            $table->integer('type')->default(1)->after('sparepart_name');
            $table->integer('amount')->default(0)->after('cost');
            $table->float('total_cost')->default(0)->after('amount');
        });

        Schema::create('service_reviews', function (Blueprint $table) {
            $table->uuid('id')->default(\Illuminate\Support\Facades\DB::raw('gen_random_uuid()'));
            $table->uuid('service_id');
            $table->uuid('user_id');
            $table->float('rating')->default(0);
            $table->text('review')->nullable();
            $table->timestamps();

            $table->primary(['id', 'service_id', 'user_id']);
            $table->foreign('service_id', 'fk_service_reviews_services1')->references('id')->on('services');
            $table->foreign('user_id', 'fk_service_reviews_users1')->references('id')->on('users');
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('rating');
        });

        Schema::table('service_details', function (Blueprint $table) {
            $table->dropColumn('feedback');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('service_photos', function (Blueprint $table) {
            $table->dropColumn('service_status');
        });

        Schema::table('user_technicians', function (Blueprint $table) {
            $table->dropColumn('geo_latitude');
            $table->float('geo_longitude')->change();
        });

        Schema::table('service_lists', function (Blueprint $table) {
            $table->dropColumn('type');
            $table->dropColumn('amount');
            $table->dropColumn('total_cost');
        });

        Schema::dropIfExists('service_reviews');

        Schema::table('services', function (Blueprint $table) {
            $table->float('rating')->default(0);
        });

        Schema::table('service_details', function (Blueprint $table) {
            $table->text('feedback')->nullable();
        });
    }
};
