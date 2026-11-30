<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration {
    public function up(): void
    {
        $roles = DB::table(config('permission.table_names.roles', 'roles'));
        if (!$roles->where('name', 'customer')->where('guard_name', 'api')->exists()) {
            $roles->insert(['name' => 'customer', 'name_alias' => 'Pelanggan', 'guard_name' => 'api', 'created_at' => now(), 'updated_at' => now()]);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // The role may already be in use, so rolling back must not delete it.
    }
};
