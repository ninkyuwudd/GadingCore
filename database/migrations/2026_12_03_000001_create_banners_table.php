<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('banners', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title', 120)->nullable();
            $table->string('image', 255);
            $table->string('link_url', 255)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['is_active', 'sort_order']);
        });

        // Give the super admin role access to the new "bannerSetting" menu so
        // it shows up in the web sidebar. Other roles can be granted access
        // from the web's Access Setting page.
        foreach (DB::table('roles')->where('name', 'super_admin')->get() as $role) {
            $menus = json_decode($role->access_menus ?? '[]', true) ?: [];
            if (!collect($menus)->contains(fn ($menu) => ($menu['name'] ?? null) === 'bannerSetting')) {
                $menus[] = ['name' => 'bannerSetting', 'actions' => ['VIEW', 'ADD', 'EDIT', 'DELETE']];
                DB::table('roles')->where('id', $role->id)->update(['access_menus' => json_encode($menus)]);
            }
        }
    }

    public function down(): void
    {
        foreach (DB::table('roles')->whereNotNull('access_menus')->get() as $role) {
            $menus = json_decode($role->access_menus, true) ?: [];
            $filtered = array_values(array_filter($menus, fn ($menu) => ($menu['name'] ?? null) !== 'bannerSetting'));
            if (count($filtered) !== count($menus)) {
                DB::table('roles')->where('id', $role->id)->update(['access_menus' => json_encode($filtered)]);
            }
        }
        Schema::dropIfExists('banners');
    }
};
