<?php
namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Entities\Permission;
use Spatie\Permission\Models\Role;
use App\Entities\Module;

class RoleAndPermissionSeeder extends Seeder
{
    public function run()
    {
        $roles = [
            'super_admin' => 'Super Admin',
            'admin' => 'Admin',
            'admin_branch' => 'Admin Cabang',
            'admin_customer' => 'Admin CS',
            'technician' => 'Teknisi',
            'head_technician' => 'Kepala Teknisi',
            'customer' => 'Pelanggan',
            // Add more roles
        ];

        $modules = [
            'analytic' => 'Analitik',
            'user' => 'Pengaturan Pengguna',
            'role-access' => 'Pengaturan Akses',
            'branch'    => 'Cabang',
            'service' => 'Booking & Service',
        ];

        $access = [
            'read' => 'View',
            'create' => 'Add',
            'edit' => 'Edit',
        ];

        foreach ($roles as $role => $alias) {
            $menus = ['accessSetting', 'userSetting', 'adminCs', 'headTechnician', 'technician', 'customer', 'machine'];
            $accessMenus = $role === 'super_admin' ? array_map(fn ($name) => [
                'name' => $name,
                'actions' => ['VIEW', 'ADD', 'EDIT', 'DELETE'],
            ], $menus) : null;
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'api'], ['name_alias' => $alias, 'access_menus' => $accessMenus === null ? null : json_encode($accessMenus)]);
        }

        foreach ($modules as $module => $moduleLabel) {
            Module::create(['id' => $module, 'name' => $moduleLabel]);

            foreach ($access as $acc => $accessLabel) {
                $name = $accessLabel;
                $key = $module .'-'.$acc;
                Permission::create(['name' => $key, 'name_alias' => $name, 'module_id' => $module, 'guard_name' => 'api']);
            }
        }
    }
}
