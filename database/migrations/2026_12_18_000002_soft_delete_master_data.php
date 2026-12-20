<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deleting a customer, user, branch, master machine or customer machine keeps
 * the row (marked deleted_at) so bookings, reports and history that point to
 * it keep working and keep showing its name.
 */
return new class extends Migration
{
    private array $tables = ['users', 'branches', 'mst_machines', 'machines'];

    public function up(): void
    {
        foreach ($this->tables as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->softDeletes();
                $table->uuid('deleted_by')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn(['deleted_at', 'deleted_by']);
            });
        }
    }
};
