<?php
namespace Database\Seeders;

use App\Entities\User;
use App\Entities\Branch;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        // Create a superadmin user
        $user = User::create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'name' => 'Superadmin',
            'email' => 'admin@gadingmurni.tech',
            'password' => bcrypt('123123'),
            'type' => 'SUPER_ADMIN',
            'is_default_password' => true
        ]);

        if ($user) {
            $user->markEmailAsVerified();

            $branch = Branch::first();

            $user->branches()->attach($branch->id);

            $user->profile()->create([
                'full_name' => 'Superadmin',
                'address_detail' => 'Jl. Superadmin',
                'address_city' => 'Superadmin',
                'address_district' => 'Superadmin',
                'address_village' => 'Superadmin',
                'address_province' => 'Superadmin',
                'address_city_id' => '1',
                'address_province_id' => '1',
                'address_district_id' => '1',
                'address_village_id' => '1',
                'address_postal_code' => '12345',
            ]);
        }

        $user->assignRole('super_admin');
    }
}
